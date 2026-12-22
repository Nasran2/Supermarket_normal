<?php

namespace App\Services;

use App\Models\Partner;
use App\Models\PartnerCapitalTransaction;
use App\Models\PartnerProfitBatch;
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
            $this->validateBalance($partner->profitTransactions()->orderBy('transaction_date')->orderBy('id')->get(), $data, 'ALLOCATION');
            $row = $partner->profitTransactions()->create($data + ['user_id' => auth()->id()]);
            Audit::record('partners.profit.pay', $row, [], $row->toArray());

            return $row;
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
            if (PartnerProfitBatch::whereDate('period_start', '<=', $data['period_end'])->whereDate('period_end', '>=', $data['period_start'])->exists()) {
                throw ValidationException::withMessages(['period_start' => 'This period overlaps an existing profit allocation. Choose a period that has not been allocated.']);
            }
            $partners = Partner::where('active', true)->orderBy('id')->lockForUpdate()->get();
            if (Money::compare(Money::sum($partners->pluck('profit_percentage')), '100.00') !== 0) {
                throw ValidationException::withMessages(['amount' => 'Active partners’ custom percentages must total exactly 100%. Edit their percentages before allocating.']);
            }
            $shares = [];
            foreach ($partners as $partner) {
                $exact = BigDecimal::of($data['amount'])->multipliedBy($partner->profit_percentage)->dividedBy(100, 6, RoundingMode::UNNECESSARY);
                $amount = (string) $exact->toScale(2, RoundingMode::DOWN);
                $shares[] = ['partner' => $partner, 'amount' => $amount, 'remainder' => $exact->minus($amount)];
            }
            // Largest remainders get the leftover cents; ties follow partner ID order.
            usort($shares, fn ($a, $b) => $b['remainder']->compareTo($a['remainder']));
            $remaining = Money::sub($data['amount'], Money::sum(array_column($shares, 'amount')));
            foreach ($shares as &$share) {
                if (Money::compare($remaining, 0) <= 0) {
                    break;
                }
                $share['amount'] = Money::add($share['amount'], '0.01');
                $remaining = Money::sub($remaining, '0.01');
            }
            unset($share);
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
