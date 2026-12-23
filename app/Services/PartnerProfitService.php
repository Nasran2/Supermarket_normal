<?php

namespace App\Services;

use App\Models\Partner;
use App\Models\PartnerProfitAdjustment;
use App\Models\PartnerProfitBatch;
use App\Models\PartnerProfitRate;
use App\Models\PartnerProfitTransaction;
use App\Support\Money;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Carbon;

/** Business-wide entitlement, independent of the cashier viewing or paying it. */
class PartnerProfitService
{
    public function cumulative(string $through): array
    {
        $partners = Partner::orderBy('id')->get();
        $rates = PartnerProfitRate::whereDate('effective_from', '<=', $through)->orderBy('effective_from')->orderBy('id')->get();
        $exact = $partners->mapWithKeys(fn ($p) => [$p->id => BigDecimal::zero()])->all();
        $net = '0.00';
        if ($rates->isNotEmpty()) {
            $first = $rates->first()->effective_from->toDateString();
            $batches = PartnerProfitBatch::whereDate('period_end', '>=', $first)->whereDate('period_start', '<=', $through)->get();
            $end = Carbon::parse($through)->addDay()->toDateString();
            $boundaries = collect([$first, $end])->merge($rates->map(fn ($r) => $r->effective_from->toDateString()))
                ->merge($batches->flatMap(fn ($b) => [$b->period_start->toDateString(), $b->period_end->copy()->addDay()->toDateString()]))
                ->filter(fn ($date) => $date >= $first && $date <= $end)->unique()->sort()->values();
            for ($i = 0; $i < $boundaries->count() - 1; $i++) {
                $from = $boundaries[$i];
                $to = Carbon::parse($boundaries[$i + 1])->subDay()->toDateString();
                // Existing manual allocations remain authoritative for their periods.
                if ($batches->contains(fn ($b) => $b->period_start->toDateString() <= $from && $b->period_end->toDateString() >= $from)) {
                    continue;
                }
                $current = $rates->filter(fn ($r) => $r->effective_from->toDateString() <= $from)->groupBy('partner_id')->map->last();
                $profit = app(ProfitLossService::class)->calculate($from, $to, businessWide: true)['net'];
                $net = Money::add($net, $profit);
                foreach ($current as $id => $rate) {
                    $exact[$id] = $exact[$id]->plus(BigDecimal::of($profit)->multipliedBy($rate->percentage)->dividedBy(100, 6, RoundingMode::UNNECESSARY));
                }
            }
        }
        $business = BigDecimal::of($net)->minus(array_reduce($exact, fn ($sum, $amount) => $sum->plus($amount), BigDecimal::zero()));
        $automatic = self::splitExact($exact + ['business' => $business], $net);
        $transactions = PartnerProfitTransaction::whereDate('transaction_date', '<=', $through)->get()->groupBy('partner_id');
        $adjustments = PartnerProfitAdjustment::whereDate('transaction_date', '<=', $through)->get()->groupBy('partner_id');
        $accounts = [];
        foreach ($partners as $partner) {
            $rows = $transactions->get($partner->id, collect());
            $manual = Money::sum($rows->where('type', 'ALLOCATION')->pluck('amount'));
            $adjusted = Money::sum($adjustments->get($partner->id, collect())->pluck('amount'));
            $paid = Money::sum($rows->where('type', 'PAYOUT')->pluck('amount'));
            $earned = $automatic[$partner->id] ?? '0.00';
            $allocated = Money::sum([$manual, $earned, $adjusted]);
            $accounts[$partner->id] = ['automatic' => $earned, 'manual' => $manual, 'adjustments' => $adjusted, 'allocated' => $allocated, 'paid' => $paid, 'balance' => Money::sub($allocated, $paid)];
        }

        return ['accounts' => collect($accounts), 'automaticNet' => $net, 'retained' => $automatic['business'] ?? '0.00'];
    }

    public function period(string $from, string $to): array
    {
        $end = $this->cumulative($to);
        $start = $this->cumulative(Carbon::parse($from)->subDay()->toDateString());
        $accounts = $end['accounts']->map(function ($row, $id) use ($start) {
            $before = $start['accounts'][$id];
            $period = [];
            foreach (['automatic', 'manual', 'adjustments', 'allocated', 'paid'] as $key) {
                $period[$key] = Money::sub($row[$key], $before[$key]);
            }

            return $period + ['opening' => $before['balance'], 'balance' => $row['balance']];
        });

        return ['accounts' => $accounts, 'summary' => app(ProfitLossService::class)->calculate($from, $to, businessWide: true),
            'retained' => Money::sub($end['retained'], $start['retained']),
            'automaticNet' => Money::sub($end['automaticNet'], $start['automaticNet'])];
    }

    /** Floor signed values, then distribute cents; includes the business remainder. */
    public static function splitExact(array $exact, string $total): array
    {
        $parts = [];
        foreach ($exact as $id => $amount) {
            $floor = $amount->toScale(2, RoundingMode::FLOOR);
            $parts[] = ['id' => $id, 'amount' => (string) $floor, 'remainder' => $amount->minus($floor)];
        }
        usort($parts, fn ($a, $b) => $b['remainder']->compareTo($a['remainder']) ?: (($a['id'] === 'business' ? PHP_INT_MAX : $a['id']) <=> ($b['id'] === 'business' ? PHP_INT_MAX : $b['id'])));
        $left = Money::sub($total, Money::sum(array_column($parts, 'amount')));
        $result = [];
        foreach ($parts as $part) {
            $extra = Money::compare($left, 0) > 0 ? '0.01' : '0.00';
            $result[$part['id']] = Money::add($part['amount'], $extra);
            $left = Money::sub($left, $extra);
        }

        return $result;
    }
}
