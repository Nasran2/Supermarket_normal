<?php

namespace App\Http\Controllers;

use App\Models\Partner;
use App\Models\PartnerCapitalTransaction;
use App\Models\PartnerProfitTransaction;
use App\Services\PartnerLedgerService;
use App\Services\PartnerProfitService;
use App\Support\Money;
use App\Support\Partners;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class PartnerPaymentController extends Controller
{
    private function kinds(Request $request, bool $recording = false): array
    {
        $kinds = [];
        if ($request->user()->hasPermission('partners.capital.view') && (! $recording || $request->user()->hasPermission('partners.capital.record'))) {
            $kinds['CAPITAL'] = 'Return investment';
        }
        if ($request->user()->hasPermission('partners.profit.view') && (! $recording || $request->user()->hasPermission('partners.profit.pay'))) {
            $kinds['PROFIT'] = 'Profit payment';
        }

        return $kinds;
    }

    public function index(Request $request)
    {
        abort_if(($request->input('kind') === 'PROFIT' || $request->input('source') === 'PROFIT') && ! Partners::profitSharing(), 404);
        $viewKinds = $this->kinds($request);
        abort_unless($viewKinds, 403);
        $recordKinds = $this->kinds($request, true);
        $filters = $request->validate([
            'kind' => ['nullable', Rule::in(['CAPITAL', 'PROFIT'])],
            'source' => ['nullable', Rule::in(array_keys($viewKinds))],
            'partner_id' => ['nullable', 'integer', 'exists:partners,id'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => array_filter(['nullable', 'date_format:Y-m-d', $request->filled('from') ? 'after_or_equal:from' : null]),
        ]);
        $kind = $filters['kind'] ?? (count($recordKinds) === 1 ? array_key_first($recordKinds) : null);
        abort_if($kind && ! isset($recordKinds[$kind]), 403);
        $relations = [];
        if (isset($recordKinds['CAPITAL'])) {
            $relations[] = 'capitalTransactions';
        }
        if (isset($recordKinds['PROFIT'])) {
            $relations[] = 'profitTransactions';
        }
        $partners = Partner::with($relations)->orderBy('name')->get();
        $profitAccounts = $kind === 'PROFIT' ? app(PartnerProfitService::class)->cumulative(today()->toDateString())['accounts'] : collect();
        $balances = $kind ? $partners->where('active', true)->mapWithKeys(fn ($partner) => [$partner->id => $kind === 'CAPITAL' ? $partner->capitalTotals()['balance'] : $profitAccounts[$partner->id]['balance']]) : collect();
        $hasBalance = $balances->contains(fn ($balance) => Money::compare($balance, '0') > 0);

        $queries = [];
        $columns = ['id', 'partner_id', 'transaction_date', 'amount', 'notes', 'user_id'];
        if (isset($viewKinds['CAPITAL'])) {
            $queries[] = PartnerCapitalTransaction::query()->where('type', 'WITHDRAWAL')->select($columns)->selectRaw("'CAPITAL' as payment_kind");
        }
        if (isset($viewKinds['PROFIT'])) {
            $queries[] = PartnerProfitTransaction::query()->where('type', 'PAYOUT')->select($columns)->selectRaw("'PROFIT' as payment_kind");
        }
        $union = array_shift($queries);
        foreach ($queries as $query) {
            $union->unionAll($query);
        }
        $query = DB::query()->fromSub($union, 'payments')
            ->join('partners', 'partners.id', '=', 'payments.partner_id')
            ->join('users', 'users.id', '=', 'payments.user_id')
            ->when($filters['source'] ?? null, fn ($q, $source) => $q->where('payments.payment_kind', $source))
            ->when($filters['partner_id'] ?? null, fn ($q, $id) => $q->where('payments.partner_id', $id))
            ->when($filters['from'] ?? null, fn ($q, $date) => $q->whereDate('payments.transaction_date', '>=', $date))
            ->when($filters['to'] ?? null, fn ($q, $date) => $q->whereDate('payments.transaction_date', '<=', $date));
        $totalPaid = Money::sum((clone $query)->pluck('payments.amount'));
        $rows = $query->select('payments.*', 'partners.name as partner_name', 'users.name as recorder_name')
            ->orderByDesc('payments.transaction_date')->orderBy('payments.payment_kind')->orderByDesc('payments.id')->paginate(20)->withQueryString();

        return view('partners.payments', compact('partners', 'balances', 'kind', 'viewKinds', 'recordKinds', 'hasBalance', 'rows', 'totalPaid'));
    }

    public function store(Request $request, PartnerLedgerService $ledger)
    {
        abort_if($request->input('kind') === 'PROFIT' && ! Partners::profitSharing(), 404);
        $data = $request->validate(['kind' => ['required', Rule::in(['CAPITAL', 'PROFIT'])], 'partner_id' => ['required', 'integer', 'exists:partners,id']]);
        abort_unless(isset($this->kinds($request, true)[$data['kind']]), 403);
        $partner = Partner::findOrFail($data['partner_id']);
        if ($data['kind'] === 'CAPITAL') {
            $ledger->recordCapital($partner, array_replace($request->all(), ['type' => 'WITHDRAWAL']));
        } else {
            $ledger->recordPayout($partner, $request->all());
        }

        return redirect()->route('partners.payments.index', ['kind' => $data['kind']])->with('success', $data['kind'] === 'CAPITAL' ? 'Investment return recorded.' : 'Profit payment recorded.');
    }
}
