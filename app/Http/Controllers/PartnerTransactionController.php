<?php

namespace App\Http\Controllers;

use App\Models\Partner;
use App\Models\PartnerCapitalTransaction;
use App\Models\PartnerProfitAdjustment;
use App\Models\PartnerProfitBatch;
use App\Models\PartnerProfitRate;
use App\Models\PartnerProfitTransaction;
use App\Services\PartnerLedgerService;
use App\Services\PartnerProfitService;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

class PartnerTransactionController extends Controller
{
    public function capital(Request $request)
    {
        return $this->history($request, false);
    }

    public function profit(Request $request, PartnerProfitService $profit)
    {
        $filters = $request->validate([
            'partner_id' => ['nullable', 'integer', 'exists:partners,id'],
            'from' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'to' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today', ...($request->filled('from') ? ['after_or_equal:from'] : [])],
            'range' => ['nullable', Rule::in(['today', 'yesterday', 'week', 'last7', 'month', 'last_month', 'year', 'all', 'custom'])],
            'tab' => ['nullable', Rule::in(['percentages', 'share', 'payment', 'history', 'adjustments'])],
            'type' => ['nullable', Rule::in(['ALLOCATION', 'PAYOUT'])],
        ]);
        if (($filters['tab'] ?? null) === 'payment') {
            abort_unless($request->user()->hasPermission('partners.profit.pay'), 403);

            return redirect()->route('partners.payments.index', ['kind' => 'PROFIT']);
        }
        $started = PartnerProfitRate::exists();
        $tab = $filters['tab'] ?? ($started ? 'share' : 'percentages');
        $range = $filters['range'] ?? ($request->filled('from') || $request->filled('to') ? 'custom' : 'month');
        $today = today();
        [$from, $to] = match ($range) {
            'today' => [$today->copy(), $today->copy()],
            'yesterday' => [$today->copy()->subDay(), $today->copy()->subDay()],
            'week' => [$today->copy()->startOfWeek(), $today->copy()],
            'last7' => [$today->copy()->subDays(6), $today->copy()],
            'last_month' => [$today->copy()->subMonthNoOverflow()->startOfMonth(), $today->copy()->subMonthNoOverflow()->endOfMonth()],
            'year' => [$today->copy()->startOfYear(), $today->copy()],
            'all' => [Carbon::parse(collect([PartnerProfitRate::min('effective_from'), PartnerProfitTransaction::min('transaction_date'), PartnerProfitAdjustment::min('transaction_date')])->filter()->min() ?? $today->toDateString()), $today->copy()],
            'custom' => [Carbon::parse($filters['from'] ?? $today->copy()->startOfMonth()->toDateString()), Carbon::parse($filters['to'] ?? $today->toDateString())],
            default => [$today->copy()->startOfMonth(), $today->copy()],
        };
        abort_if($from->gt($to), 422, 'The start date must be on or before the end date.');
        $from = $from->toDateString();
        $to = $to->toDateString();
        $partners = Partner::orderBy('name')->get();
        $selectedPartners = $partners->when($filters['partner_id'] ?? null, fn ($rows, $id) => $rows->where('id', $id));
        $period = $profit->period($from, $to);
        $accounts = $period['accounts']->only($selectedPartners->pluck('id')->all());
        $overview = ['allocated' => Money::sum($accounts->pluck('allocated')), 'paid' => Money::sum($accounts->pluck('paid')), 'balance' => Money::sum($accounts->pluck('balance'))];
        $percentageTotal = Money::sum($partners->where('active', true)->pluck('profit_percentage'));
        $query = PartnerProfitTransaction::with(['partner', 'user', 'batch'])
            ->when($filters['partner_id'] ?? null, fn ($q, $id) => $q->where('partner_id', $id))
            ->whereDate('transaction_date', '>=', $from)->whereDate('transaction_date', '<=', $to)
            ->when($filters['type'] ?? null, fn ($q, $type) => $q->where('type', $type));
        $rows = $query->orderByDesc('transaction_date')->orderByDesc('id')->paginate(30)->withQueryString();
        $adjustments = PartnerProfitAdjustment::with(['partner', 'user'])
            ->when($filters['partner_id'] ?? null, fn ($q, $id) => $q->where('partner_id', $id))
            ->whereDate('transaction_date', '>=', $from)->whereDate('transaction_date', '<=', $to)
            ->orderByDesc('transaction_date')->orderByDesc('id')->paginate(20, ['*'], 'adjustments_page')->withQueryString();
        $rates = PartnerProfitRate::with(['partner', 'user'])->orderByDesc('effective_from')->orderByDesc('id')->paginate(20, ['*'], 'rates_page')->withQueryString();
        $todayRates = PartnerProfitRate::whereDate('effective_from', '<=', today()->toDateString())->orderBy('effective_from')->orderBy('id')->get()->groupBy('partner_id')->map->last();

        return view('partners.profit', compact('partners', 'selectedPartners', 'accounts', 'period', 'overview', 'percentageTotal', 'rows', 'adjustments', 'rates', 'todayRates', 'started', 'tab', 'range', 'from', 'to'));
    }

    private function history(Request $request, bool $profit)
    {
        $filters = $request->validate([
            'partner_id' => ['nullable', 'integer', 'exists:partners,id'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => array_filter(['nullable', 'date_format:Y-m-d', $request->filled('from') ? 'after_or_equal:from' : null]),
            'type' => ['nullable', Rule::in($profit ? ['ALLOCATION', 'PAYOUT'] : ['INVESTMENT', 'WITHDRAWAL'])],
            ...($profit ? ['tab' => ['nullable', Rule::in(['percentages', 'share', 'payment', 'history'])]] : []),
        ]);
        $query = ($profit ? PartnerProfitTransaction::query()->with('batch') : PartnerCapitalTransaction::query())->with(['partner', 'user'])
            ->when($filters['partner_id'] ?? null, fn ($q, $id) => $q->where('partner_id', $id))
            ->when($filters['from'] ?? null, fn ($q, $date) => $q->whereDate('transaction_date', '>=', $date))
            ->when($filters['to'] ?? null, fn ($q, $date) => $q->whereDate('transaction_date', '<=', $date))
            ->when($filters['type'] ?? null, fn ($q, $type) => $q->where('type', $type));
        $incoming = $profit ? 'ALLOCATION' : 'INVESTMENT';
        $outgoing = $profit ? 'PAYOUT' : 'WITHDRAWAL';
        $totals = ['incoming' => Money::sum((clone $query)->where('type', $incoming)->pluck('amount')), 'outgoing' => Money::sum((clone $query)->where('type', $outgoing)->pluck('amount'))];
        $rows = $query->orderByDesc('transaction_date')->orderByDesc('id')->paginate(30)->withQueryString();
        $partners = Partner::when($profit, fn ($q) => $q->with('profitTransactions'))->orderBy('name')->get();
        $percentageTotal = Money::sum($partners->where('active', true)->pluck('profit_percentage'));
        $batches = $profit ? PartnerProfitBatch::orderByDesc('transaction_date')->orderByDesc('id')->paginate(10, ['*'], 'batches_page')->withQueryString() : null;

        return view('partners.history', compact('profit', 'rows', 'partners', 'totals', 'percentageTotal', 'batches'));
    }

    public function storeCapital(Request $request, PartnerLedgerService $ledger)
    {
        $data = $request->validate(['partner_id' => ['required', 'integer', 'exists:partners,id']]);
        $ledger->recordCapital(Partner::findOrFail($data['partner_id']), $request->all());

        return back()->with('success', 'Capital transaction recorded.');
    }

    public function percentages(Request $request, PartnerLedgerService $ledger)
    {
        $ledger->savePercentages($request->all());

        return redirect()->route('partners.profit.index', ['tab' => 'share'])->with('success', 'Percentages saved. Profit is calculated automatically; later changes take effect tomorrow.');
    }

    public function allocate(Request $request, PartnerLedgerService $ledger)
    {
        $ledger->allocate($request->all());

        return redirect()->route('partners.profit.index', ['tab' => 'history'])->with('success', 'Profit shared. Each partner’s amount is saved. Record a payment after you pay them.');
    }

    public function adjust(Request $request, PartnerLedgerService $ledger)
    {
        $data = $request->validate(['partner_id' => ['required', 'integer', 'exists:partners,id']]);
        $ledger->adjust(Partner::findOrFail($data['partner_id']), $request->all());

        return redirect()->route('partners.profit.index', ['tab' => 'adjustments', 'range' => 'all'])->with('success', 'Profit adjustment recorded. The original calculation and payments are preserved.');
    }

    public function payout(Request $request, PartnerLedgerService $ledger)
    {
        $data = $request->validate(['partner_id' => ['required', 'integer', 'exists:partners,id']]);
        $ledger->recordPayout(Partner::findOrFail($data['partner_id']), $request->all());

        return redirect()->route('partners.profit.index', ['tab' => 'history'])->with('success', 'Partner payment recorded.');
    }
}
