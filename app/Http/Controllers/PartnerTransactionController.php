<?php

namespace App\Http\Controllers;

use App\Models\Partner;
use App\Models\PartnerCapitalTransaction;
use App\Models\PartnerProfitBatch;
use App\Models\PartnerProfitTransaction;
use App\Services\PartnerLedgerService;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PartnerTransactionController extends Controller
{
    public function capital(Request $request)
    {
        return $this->history($request, false);
    }

    public function profit(Request $request)
    {
        return $this->history($request, true);
    }

    private function history(Request $request, bool $profit)
    {
        $filters = $request->validate([
            'partner_id' => ['nullable', 'integer', 'exists:partners,id'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => array_filter(['nullable', 'date_format:Y-m-d', $request->filled('from') ? 'after_or_equal:from' : null]),
            'type' => ['nullable', Rule::in($profit ? ['ALLOCATION', 'PAYOUT'] : ['INVESTMENT', 'WITHDRAWAL'])],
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
        $partners = Partner::orderBy('name')->get();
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

    public function allocate(Request $request, PartnerLedgerService $ledger)
    {
        $ledger->allocate($request->all());

        return back()->with('success', 'Profit allocated using the saved custom percentages.');
    }

    public function payout(Request $request, PartnerLedgerService $ledger)
    {
        $data = $request->validate(['partner_id' => ['required', 'integer', 'exists:partners,id']]);
        $ledger->recordPayout(Partner::findOrFail($data['partner_id']), $request->all());

        return back()->with('success', 'Profit payout recorded.');
    }
}
