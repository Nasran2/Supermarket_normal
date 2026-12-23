<?php

namespace App\Services;

use App\Models\Partner;
use App\Models\PartnerCapitalTransaction;
use App\Models\PartnerProfitAdjustment;
use App\Models\PartnerProfitBatch;
use App\Models\PartnerProfitRate;
use App\Models\PartnerProfitTransaction;
use App\Models\Setting;
use App\Support\Audit;
use App\Support\Money;
use App\Support\Partners;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PartnerLedgerService
{
    public static function amountRules(): array
    {
        return ['required', 'numeric', 'regex:/^\d{1,12}(\.\d{1,2})?$/D', 'gt:0', 'max:999999999999.99'];
    }

    public static function transactionRules(): array
    {
        return ['transaction_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'], 'amount' => self::amountRules(), 'notes' => ['nullable', 'string', 'max:2000'], 'request_token' => ['required', 'uuid']];
    }

    private function lockProfitSetting(): void
    {
        $setting = Setting::where('key', 'partner_profit_sharing')->lockForUpdate()->first();
        abort_unless(Partners::enabled() && $setting && json_decode($setting->value, true) === true, 404);
    }

    /** Check the whole dated ledger, including the effect on later withdrawals/payouts. */
    private function validateBalance($rows, array $data, string $incoming): void
    {
        $entries = $rows->map(fn ($row) => ['transaction_date' => $row->transaction_date->toDateString(), 'type' => $row->type, 'amount' => $row->amount])->all();
        $entries[] = $data;
        $balance = '0.00';
        // Stable sorting places a new entry after existing entries on the same date.
        usort($entries, fn ($a, $b) => strcmp($a['transaction_date'], $b['transaction_date']));
        foreach ($entries as $entry) {
            $balance = $entry['type'] === $incoming ? Money::add($balance, $entry['amount']) : Money::sub($balance, $entry['amount']);
            if (Money::compare($balance, 0) < 0) {
                throw ValidationException::withMessages(['amount' => 'This transaction would overdraw the dated balance. Check the amount and date.']);
            }
        }
    }

    public function recordCapital(Partner $partner, array $input): PartnerCapitalTransaction
    {
        abort_unless(Partners::enabled(), 404);
        $data = Validator::make($input, self::transactionRules() + ['type' => ['required', 'in:INVESTMENT,WITHDRAWAL']])->validate();
        $data['amount'] = Money::round($data['amount']);

        return DB::transaction(function () use ($partner, $data) {
            $partner = Partner::whereKey($partner->id)->lockForUpdate()->firstOrFail();
            if ($existing = PartnerCapitalTransaction::where('request_token', $data['request_token'])->first()) {
                $this->assertRetry($existing, $data + ['partner_id' => $partner->id]);

                return $existing;
            }
            $this->assertActive($partner);
            $this->validateBalance($partner->capitalTransactions()->orderBy('transaction_date')->orderBy('id')->get(), $data, 'INVESTMENT');
            $row = $partner->capitalTransactions()->create($data + ['user_id' => auth()->id()]);
            Audit::record('partners.capital.record', $row, [], $row->toArray());

            return $row;
        }, 3);
    }

    public function recordPayout(Partner $partner, array $input): PartnerProfitTransaction
    {
        abort_unless(Partners::enabled(), 404);
        $data = Validator::make($input, self::transactionRules())->validate();
        $data['amount'] = Money::round($data['amount']);
        $data['type'] = 'PAYOUT';

        return DB::transaction(function () use ($partner, $data) {
            $this->lockProfitSetting();
            $partner = Partner::whereKey($partner->id)->lockForUpdate()->firstOrFail();
            if ($existing = PartnerProfitTransaction::where('request_token', $data['request_token'])->first()) {
                $this->assertRetry($existing, $data + ['partner_id' => $partner->id]);

                return $existing;
            }
            $this->assertActive($partner);
            $dates = $partner->profitTransactions()->where('type', 'PAYOUT')->whereDate('transaction_date', '>=', $data['transaction_date'])->pluck('transaction_date')->map(fn ($date) => $date->toDateString());
            foreach ($dates->push($data['transaction_date'], today()->toDateString())->unique() as $date) {
                $balance = app(PartnerProfitService::class)->cumulative($date)['accounts'][$partner->id]['balance'];
                if (Money::compare($balance, $data['amount']) < 0) {
                    throw ValidationException::withMessages(['amount' => 'This payment exceeds the available dated unpaid profit. Check the amount and date.']);
                }
            }
            $row = $partner->profitTransactions()->create($data + ['user_id' => auth()->id()]);
            Audit::record('partners.profit.pay', $row, [], $row->toArray());

            return $row;
        }, 3);
    }

    public function savePercentages(array $input): void
    {
        abort_unless(Partners::enabled(), 404);
        $data = Validator::make($input, [
            'shares' => ['required', 'array'],
            'shares.*' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:100'],
            'start_date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
        ])->validate();

        DB::transaction(function () use ($data) {
            $this->lockProfitSetting();
            $partners = Partner::orderBy('id')->lockForUpdate()->get()->where('active', true);
            $expected = $partners->pluck('id')->map(fn ($id) => (string) $id)->sort()->values()->all();
            $submitted = collect(array_keys($data['shares']))->map(fn ($id) => (string) $id)->sort()->values()->all();
            if ($expected !== $submitted) {
                throw ValidationException::withMessages(['shares' => 'The active partner list changed. Reload the page and enter percentages for every active partner.']);
            }
            if (Money::compare(Money::sum($data['shares']), '100.00') > 0) {
                throw ValidationException::withMessages(['shares' => 'Partner percentages cannot exceed 100% in total. The rest stays with the business.']);
            }
            $started = PartnerProfitRate::exists();
            if ($started && ! empty($data['start_date'])) {
                throw ValidationException::withMessages(['start_date' => 'Automatic sharing has already started. Percentage changes apply from tomorrow.']);
            }
            $date = $started ? today()->addDay()->toDateString() : ($data['start_date'] ?? today()->toDateString());
            foreach ($partners as $partner) {
                $percentage = Money::round((string) $data['shares'][$partner->id]);
                if ($partner->profit_percentage === $percentage && PartnerProfitRate::where('partner_id', $partner->id)->exists()) {
                    continue;
                }
                $before = ['profit_percentage' => $partner->profit_percentage];
                $partner->update(['profit_percentage' => $percentage]);
                $this->writeRate($partner, $date, $percentage);
                Audit::record('partners.profit.percentages', $partner, $before, ['profit_percentage' => $percentage]);
            }
            $this->assertRateLimit();
        }, 3);
    }

    public function allocate(array $input): PartnerProfitBatch
    {
        abort_unless(Partners::enabled(), 404);
        $data = Validator::make($input, self::transactionRules() + [
            'period_start' => ['required', 'date_format:Y-m-d', 'before_or_equal:period_end'],
            'period_end' => ['required', 'date_format:Y-m-d', 'before_or_equal:transaction_date'],
        ])->validate();
        $data['amount'] = Money::round($data['amount']);

        return DB::transaction(function () use ($data) {
            $this->lockProfitSetting();
            if ($existing = PartnerProfitBatch::where('request_token', $data['request_token'])->first()) {
                $this->assertRetry($existing, $data);

                return $existing;
            }
            if (PartnerProfitRate::exists()) {
                throw ValidationException::withMessages(['amount' => 'Profit is now calculated automatically. Use a dated adjustment to record a correction.']);
            }
            if (PartnerProfitBatch::whereDate('period_start', '<=', $data['period_end'])->whereDate('period_end', '>=', $data['period_start'])->exists()) {
                throw ValidationException::withMessages(['period_start' => 'This period overlaps an existing profit allocation. Choose a period that has not been allocated.']);
            }
            $partners = Partner::where('active', true)->orderBy('id')->lockForUpdate()->get();
            if (Money::compare(Money::sum($partners->pluck('profit_percentage')), '100.00') > 0) {
                throw ValidationException::withMessages(['amount' => 'Partner percentages cannot exceed 100%. The remainder stays with the business.']);
            }
            $exact = [];
            foreach ($partners as $partner) {
                $exact[$partner->id] = BigDecimal::of($data['amount'])->multipliedBy($partner->profit_percentage)->dividedBy(100, 6, RoundingMode::UNNECESSARY);
            }
            $sum = array_reduce($exact, fn ($sum, $amount) => $sum->plus($amount), BigDecimal::zero());
            $amounts = PartnerProfitService::splitExact($exact + ['business' => BigDecimal::of($data['amount'])->minus($sum)], $data['amount']);
            $shares = $partners->map(fn ($partner) => ['partner' => $partner, 'amount' => $amounts[$partner->id]]);
            $batch = PartnerProfitBatch::create($data + ['user_id' => auth()->id(), 'source' => 'MANUAL']);
            foreach ($shares as $share) {
                // Retain zero shares too, so the full percentage snapshot remains available.
                $row = $share['partner']->profitTransactions()->create([
                    'partner_profit_batch_id' => $batch->id, 'percentage' => $share['partner']->profit_percentage,
                    'request_token' => (string) Str::uuid(), 'transaction_date' => $data['transaction_date'],
                    'type' => 'ALLOCATION', 'amount' => $share['amount'], 'notes' => $data['notes'] ?? null, 'user_id' => auth()->id(),
                ]);
                Audit::record('partners.profit.allocate', $row, [], $row->toArray());
            }
            Audit::record('partners.profit.batch', $batch, [], $batch->toArray());

            return $batch;
        }, 3);
    }

    public function lockConfiguration(): void
    {
        Setting::where('key', 'partner_profit_sharing')->lockForUpdate()->first();
    }

    /** Called inside the profile transaction, after locking configuration first. */
    public function syncProfileRate(Partner $partner, array $before, bool $percentageSubmitted): void
    {
        $hasRate = PartnerProfitRate::where('partner_id', $partner->id)->exists();
        if (! $hasRate && (! $percentageSubmitted || ! $partner->active || Money::compare($partner->profit_percentage ?? '0', '0') === 0)) {
            return;
        }
        $changed = ($before['active'] ?? null) !== $partner->active || Money::compare((string) ($before['profit_percentage'] ?? 0), $partner->profit_percentage) !== 0;
        if ((! $hasRate && ! $percentageSubmitted) || ($hasRate && ! $changed)) {
            return;
        }
        $date = $hasRate ? today()->addDay()->toDateString() : today()->toDateString();
        $this->writeRate($partner, $date, $partner->active ? $partner->profit_percentage : '0.00');
        $this->assertRateLimit();
    }

    private function writeRate(Partner $partner, string $date, string $percentage): void
    {
        $row = PartnerProfitRate::firstOrNew(['partner_id' => $partner->id, 'effective_from' => $date]);
        $before = $row->exists ? $row->toArray() : [];
        $row->fill(['percentage' => $percentage, 'user_id' => auth()->id()])->save();
        Audit::record('partners.profit.rate', $row, $before, $row->toArray());
    }

    private function assertRateLimit(): void
    {
        $rates = PartnerProfitRate::orderBy('effective_from')->orderBy('id')->get();
        foreach ($rates->pluck('effective_from')->map->toDateString()->unique() as $date) {
            $current = $rates->filter(fn ($r) => $r->effective_from->toDateString() <= $date)->groupBy('partner_id')->map->last();
            if (Money::compare(Money::sum($current->pluck('percentage')), '100') > 0) {
                throw ValidationException::withMessages(['shares' => 'These percentages exceed 100% on '.$date.'. Update the partner percentages together on Profit sharing.']);
            }
        }
    }

    public function adjust(Partner $partner, array $input): PartnerProfitAdjustment
    {
        abort_unless(Partners::enabled(), 404);
        $data = Validator::make($input, [
            'transaction_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'amount' => ['required', 'numeric', 'regex:/^-?\\d{1,12}(\\.\\d{1,2})?$/D', 'not_in:0', 'min:-999999999999.99', 'max:999999999999.99'],
            'reason' => ['required', 'string', 'max:2000'], 'request_token' => ['required', 'uuid'],
        ])->validate();
        $data['amount'] = Money::round($data['amount']);
        if (Money::compare($data['amount'], '0') === 0 || trim($data['reason']) === '') {
            throw ValidationException::withMessages(['amount' => 'Enter a non-zero correction and a reason.']);
        }

        return DB::transaction(function () use ($partner, $data) {
            $this->lockProfitSetting();
            $partner = Partner::whereKey($partner->id)->lockForUpdate()->firstOrFail();
            if ($existing = PartnerProfitAdjustment::where('request_token', $data['request_token'])->first()) {
                $this->assertRetry($existing, $data + ['partner_id' => $partner->id]);

                return $existing;
            }
            $this->assertActive($partner);
            $row = PartnerProfitAdjustment::create($data + ['partner_id' => $partner->id, 'user_id' => auth()->id()]);
            Audit::record('partners.profit.adjust', $row, [], $row->toArray());

            return $row;
        }, 3);
    }

    private function assertActive(Partner $partner): void
    {
        if (! $partner->active) {
            throw ValidationException::withMessages(['partner_id' => 'Reactivate this partner before recording transactions.']);
        }
    }

    private function assertRetry($existing, array $data): void
    {
        foreach ($data as $key => $value) {
            $stored = $existing->getAttribute($key);
            if ($stored instanceof \DateTimeInterface) {
                $stored = $stored->format('Y-m-d');
            }
            if ((string) $stored !== (string) $value) {
                throw ValidationException::withMessages(['request_token' => 'This submission token was already used for a different transaction. Reload the form.']);
            }
        }
    }
}
