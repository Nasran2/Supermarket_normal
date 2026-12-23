<?php

namespace App\Http\Controllers;

use App\Models\Partner;
use App\Services\PartnerLedgerService;
use App\Support\Audit;
use App\Support\Partners;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class PartnerController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate(['q' => ['nullable', 'string', 'max:150'], 'active' => ['nullable', 'in:0,1']]);
        $rows = Partner::with('capitalTransactions')->when($filters['q'] ?? null, fn ($q, $value) => $q->where(fn ($q) => $q->where('name', 'like', '%'.$value.'%')->orWhere('phone', 'like', '%'.$value.'%')->orWhere('email', 'like', '%'.$value.'%')))
            ->when(isset($filters['active']), fn ($q) => $q->where('active', $filters['active']))->orderBy('name')->paginate(20)->withQueryString();

        return view('partners.index', compact('rows'));
    }

    public function create()
    {
        return view('partners.form', ['partner' => new Partner(['active' => true, 'profit_percentage' => '0.00'])]);
    }

    public function store(Request $request)
    {
        $data = $this->validatePartner($request);
        $partner = DB::transaction(function () use ($data) {
            app(PartnerLedgerService::class)->lockConfiguration();
            $partner = Partner::create($data);
            app(PartnerLedgerService::class)->syncProfileRate($partner, [], array_key_exists('profit_percentage', $data));
            Audit::record('partners.create', $partner, [], $partner->toArray());

            return $partner;
        });

        return redirect()->route('partners.show', $partner)->with('success', 'Partner added.');
    }

    public function show(Partner $partner)
    {
        return view('partners.show', compact('partner'));
    }

    public function edit(Partner $partner)
    {
        return view('partners.form', compact('partner'));
    }

    public function update(Request $request, Partner $partner)
    {
        $data = $this->validatePartner($request);
        DB::transaction(function () use ($data, $partner) {
            app(PartnerLedgerService::class)->lockConfiguration();
            $partner = Partner::whereKey($partner->id)->lockForUpdate()->firstOrFail();
            $before = $partner->toArray();
            $partner->update($data);
            app(PartnerLedgerService::class)->syncProfileRate($partner, $before, array_key_exists('profit_percentage', $data));
            Audit::record('partners.edit', $partner, $before, $partner->toArray());
        });

        return redirect()->route('partners.show', $partner)->with('success', 'Partner saved.');
    }

    public function deactivate(Partner $partner)
    {
        DB::transaction(function () use ($partner) {
            app(PartnerLedgerService::class)->lockConfiguration();
            $partner = Partner::whereKey($partner->id)->lockForUpdate()->firstOrFail();
            $before = $partner->toArray();
            $partner->update(['active' => false]);
            app(PartnerLedgerService::class)->syncProfileRate($partner, $before, false);
            Audit::record('partners.deactivate', $partner, $before, $partner->toArray());
        });

        return back()->with('success', 'Partner deactivated. Existing records are preserved.');
    }

    private function validatePartner(Request $request): array
    {
        $profitAllowed = Partners::profitSharing() && $request->user()->hasPermission('partners.profit.allocate');
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'], 'phone' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:150'], 'address' => ['nullable', 'string', 'max:2000'], 'notes' => ['nullable', 'string', 'max:2000'],
            'profit_percentage' => ['sometimes', Rule::prohibitedIf(! $profitAllowed), 'required', 'numeric', 'decimal:0,2', 'min:0', 'max:100'],
            'active' => ['sometimes', 'boolean', Rule::prohibitedIf(! $request->user()->hasPermission('partners.deactivate'))],
        ]);

        return $data;
    }
}
