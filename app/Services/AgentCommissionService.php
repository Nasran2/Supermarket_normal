<?php

namespace App\Services;

use App\Models\AgentSaleCommission;
use App\Models\Sale;
use App\Models\SaleReturn;
use App\Support\Agents;
use App\Support\Audit;
use App\Support\Money;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;

class AgentCommissionService
{
    public function allocate(Sale $sale, array $snapshots, int $userId): void
    {
        if (! Agents::enabled() || ! $snapshots) {
            return;
        }
        DB::transaction(function () use ($sale, $snapshots, $userId) {
            $sale = Sale::withoutGlobalScopes()->whereKey($sale->id)->lockForUpdate()->firstOrFail();
            [$bill, $profit] = $this->bases($sale);
            foreach ($snapshots as $snapshot) {
                if (AgentSaleCommission::where('sale_id', $sale->id)->where('agent_id', $snapshot['id'])->exists()) {
                    continue;
                }
                $base = $snapshot['commission_basis'] === 'PROFIT' ? $profit : $bill;
                $amount = $snapshot['commission_type'] === 'FIXED' ? $snapshot['commission_value'] : Money::percent($base, $snapshot['commission_value']);
                $commission = AgentSaleCommission::create(['agent_id' => $snapshot['id'], 'sale_id' => $sale->id, 'commission_type' => $snapshot['commission_type'], 'commission_basis' => $snapshot['commission_basis'], 'commission_value' => $snapshot['commission_value'], 'bill_amount' => $bill, 'profit_amount' => $profit, 'base_amount' => $base, 'amount' => $amount, 'allocated_at' => now()]);
                $this->entry($commission, 'sale', $amount, 'Commission earned', $sale->sold_at->toDateString(), $userId);
                Audit::record('agents.commission.allocate', $commission, [], $commission->toArray());
            }
        });
    }

    private function bases(Sale $sale): array
    {
        $bill = $sale->sale_amount; // Tax-inclusive, after all discounts, before customer payment fees.
        $revenue = $sale->tax['base'] ?? $bill;
        $businessFees = Money::sum($sale->payments()->where('charge_bearer', 'BUSINESS')->effective()->pluck('processing_charge'));
        $profit = Money::sub(Money::sub($revenue, $sale->cost_total), $businessFees);

        return [$bill, Money::compare($profit, 0) > 0 ? $profit : '0.00'];
    }

    /** Existing accounts continue to reconcile sale corrections even while agent UI is disabled. */
    public function reconcile(Sale $sale, string $eventKey, string $description, int $userId, bool $revision = false): void
    {
        DB::transaction(function () use ($sale, $eventKey, $description, $userId, $revision) {
            $sale = Sale::withoutGlobalScopes()->whereKey($sale->id)->lockForUpdate()->firstOrFail();
            $commissions = AgentSaleCommission::where('sale_id', $sale->id)->whereNotNull('allocated_at')->orderBy('id')->lockForUpdate()->get();
            if ($commissions->isEmpty()) {
                return;
            }
            if ($revision) {
                [$bill, $profit] = $this->bases($sale);
            }
            // Only verified lines tied to this bill affect its commission, including linked no-receipt returns.
            $returned = DB::table('sale_return_items')->join('sale_returns', 'sale_returns.id', '=', 'sale_return_items.sale_return_id')->join('sale_items', 'sale_items.id', '=', 'sale_return_items.sale_item_id')->where('sale_items.sale_id', $sale->id)->where('sale_returns.status', 'COMPLETED')->get(['sale_return_items.amount', 'sale_return_items.quantity', 'sale_return_items.sale_item_id']);
            $returnedAmount = Money::sum($returned->pluck('amount'));
            $fullyReturned = $sale->items()->get()->every(fn ($item) => Money::compare($returned->where('sale_item_id', $item->id)->reduce(fn ($sum, $line) => Money::quantity($sum, $line->quantity), '0.000'), $item->quantity) >= 0);
            foreach ($commissions as $commission) {
                if ($commission->entries()->where('event_key', $eventKey)->exists()) {
                    continue;
                }
                $before = $commission->toArray();
                if ($revision) {
                    $commission->bill_amount = $bill;
                    $commission->profit_amount = $profit;
                    $commission->base_amount = $commission->commission_basis === 'PROFIT' ? $profit : $bill;
                }
                $initial = $commission->commission_type === 'FIXED' ? $commission->commission_value : Money::percent($commission->base_amount, $commission->commission_value);
                $target = $initial;
                if ($sale->status !== 'ACTIVE' || $fullyReturned) {
                    $target = '0.00';
                } elseif ($commission->commission_type === 'PERCENT' && Money::compare($returnedAmount, 0) > 0 && Money::compare($commission->bill_amount, 0) > 0) {
                    $remaining = Money::sub($commission->bill_amount, $returnedAmount);
                    if (Money::compare($remaining, 0) < 0) {
                        $remaining = '0.00';
                    }
                    // Cumulative calculation avoids penny drift over multiple partial returns.
                    $target = (string) BigDecimal::of($initial)->multipliedBy($remaining)->dividedBy($commission->bill_amount, 2, RoundingMode::HALF_UP);
                }
                $delta = Money::sub($target, $commission->amount);
                $commission->amount = $target;
                $commission->save();
                $this->entry($commission, $eventKey, $delta, $description, today()->toDateString(), $userId);
                Audit::record('agents.commission.adjust', $commission, $before, ['commission' => $commission->toArray(), 'event' => $eventKey, 'amount' => $delta]);
            }
        });
    }

    public function reconcileReturn(SaleReturn $return, int $userId, bool $cancelled = false): void
    {
        $ids = DB::table('sale_items')->whereIn('id', $return->items()->whereNotNull('sale_item_id')->pluck('sale_item_id'))->pluck('sale_id')->unique()->sort();
        foreach ($ids as $id) {
            if ($sale = Sale::withoutGlobalScopes()->find($id)) {
                $this->reconcile($sale, ($cancelled ? 'return-cancel:' : 'return:').$return->id, ($cancelled ? 'Return cancelled · ' : 'Return · ').$return->reference, $userId);
            }
        }
    }

    private function entry(AgentSaleCommission $commission, string $key, string $amount, string $description, string $date, int $userId): void
    {
        $commission->entries()->create(['event_key' => $key, 'amount' => $amount, 'description' => $description, 'entry_date' => $date, 'user_id' => $userId]);
    }
}
