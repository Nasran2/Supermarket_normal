<?php

namespace App\Services;

use App\Models\Agent;
use App\Models\AgentCommissionEntry;
use App\Models\Sale;
use App\Models\User;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AgentStatementService
{
    public function build(Agent $agent, Request $request): array
    {
        abort_unless($request->user()?->hasPermission('agents.commission.view'), 403);
        $filters = $request->validate(['range' => ['nullable', 'in:all,today,last7,month,custom'], 'from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d', ...($request->filled('from') ? ['after_or_equal:from'] : [])]]);
        $range = $filters['range'] ?? ($request->filled('from') || $request->filled('to') ? 'custom' : 'all');
        [$from, $to] = match ($range) {
            'today' => [today()->toDateString(), today()->toDateString()],
            'last7' => [today()->subDays(6)->toDateString(), today()->toDateString()],
            'month' => [today()->startOfMonth()->toDateString(), today()->toDateString()],
            'custom' => [$filters['from'] ?? null, $filters['to'] ?? null],
            default => [null, null],
        };
        $entries = AgentCommissionEntry::whereHas('commission', fn ($q) => $q->where('agent_id', $agent->id));
        $payments = $agent->payments();
        $inPeriod = fn ($q, $column) => $q->when($from, fn ($q) => $q->whereDate($column, '>=', $from))->when($to, fn ($q) => $q->whereDate($column, '<=', $to));
        $earned = Money::sum($inPeriod(clone $entries, 'entry_date')->pluck('amount'));
        $paid = Money::sum($inPeriod(clone $payments, 'paid_on')->pluck('amount'));
        $opening = $from ? Money::sub(Money::sum((clone $entries)->whereDate('entry_date', '<', $from)->pluck('amount')), Money::sum((clone $payments)->whereDate('paid_on', '<', $from)->pluck('amount'))) : '0.00';
        $balance = Money::sub(Money::add($opening, $earned), $paid);
        $commissions = $inPeriod($agent->commissions()->with(['sale', 'entries' => fn ($q) => $q->when($to, fn ($q) => $q->whereDate('entry_date', '<=', $to))]), 'created_at')->orderByDesc('id')->paginate(15, ['*'], 'bills_page')->withQueryString();
        $credits = DB::table('agent_commission_entries as e')->join('agent_sale_commissions as c', 'c.id', '=', 'e.agent_sale_commission_id')->where('c.agent_id', $agent->id)->selectRaw("e.id, e.entry_date as dated_on, e.created_at, e.amount, e.description, e.user_id, c.sale_id, NULL as reference, 'COMMISSION' as kind");
        $debits = DB::table('agent_payments')->where('agent_id', $agent->id)->selectRaw("id, paid_on as dated_on, created_at, amount, notes as description, user_id, NULL as sale_id, reference, 'PAYMENT' as kind");
        $history = $inPeriod(DB::query()->fromSub($credits->unionAll($debits), 'ledger'), 'dated_on')->orderByDesc('dated_on')->orderByDesc('created_at')->orderByDesc('id')->orderBy('kind')->paginate(20, ['*'], 'history_page')->withQueryString();
        $historySales = Sale::whereIn('id', $history->pluck('sale_id')->filter())->get()->keyBy('id');
        $historyUsers = User::whereIn('id', $history->pluck('user_id'))->get()->keyBy('id');

        $legacyReferrals = $agent->commissions()->whereNull('allocated_at')->count();

        return compact('legacyReferrals', 'range', 'from', 'to', 'earned', 'paid', 'opening', 'balance', 'commissions', 'history', 'historySales', 'historyUsers');
    }
}
