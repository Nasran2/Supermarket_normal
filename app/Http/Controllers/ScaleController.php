<?php

namespace App\Http\Controllers;

use App\Http\Requests\CheckoutRequest;
use App\Models\Product;
use App\Models\ScaleProduct;
use App\Models\Setting;
use App\Services\RegisterService;
use App\Services\SaleService;
use App\Services\ScaleService;
use App\Services\SettingsService;
use App\Support\Audit;
use App\Support\Registers;
use App\Support\Scale;
use Illuminate\Http\Request;

class ScaleController extends Controller
{
    public function settings(Request $request)
    {
        $q = trim((string) $request->query('q', ''));

        return view('settings.scale', [
            'values' => Scale::settings(), 'fields' => config('scale'),
            'mappings' => ScaleProduct::with('product.unit')->orderBy('id')->paginate(30),
            'candidates' => $q === '' ? collect() : Product::with('unit')->forPos()->where('active', true)->whereHas('unit', fn ($u) => $u->whereIn('short_name', ['kg', 'g']))->where(fn ($p) => $p->searchName($q)->orWhere('sku', $q))->orderBy('name')->limit(30)->get(),
        ]);
    }

    public function update(Request $request, SettingsService $settings)
    {
        $rules = [];
        foreach (config('scale') as $key => $f) {
            if ($f[1] === 'checkbox') {
                $request->merge([$key => $request->boolean($key)]);
            }
            $rules[$key] = $f[3];
        }
        $data = $request->validate($rules);
        $before = Scale::settings();
        $settings->put('scale', $data);
        Audit::record('settings.scale', Setting::where('group', 'scale')->firstOrFail(), $before, $data);

        return back()->with('success', 'Scale settings saved. Reload the POS to apply connection changes.');
    }

    public function map(Request $request, ScaleService $service)
    {
        $data = $request->validate(['product_id' => ['required', 'integer', 'exists:products,id']]);
        $product = Product::with('unit')->findOrFail($data['product_id']);
        if (! $product->active || ! $product->available_for_pos || ! $product->unit->active || ! in_array($product->unit->short_name, ['kg', 'g']) || ($product->unit->short_name === 'kg' && ! $product->unit->allow_decimal)) {
            $service->fail('Choose an active POS product whose primary unit is kg (decimal quantities enabled) or g.');
        }
        $mapping = ScaleProduct::updateOrCreate(['product_id' => $product->id], ['mass_unit' => $product->unit->short_name]);
        Audit::record('scale.mapping', $mapping, [], $mapping->getAttributes());

        return back()->with('success', 'Product enabled for live weighing. Select it in the POS scale popup.');
    }

    public function unmap(ScaleProduct $mapping)
    {
        Audit::record('scale.unmap', $mapping, $mapping->getAttributes(), []);
        $mapping->delete();

        return back()->with('success', 'Product removed from scale selection.');
    }

    public function guide()
    {
        return response()->download(base_path('output/pdf/scale-client-guide.pdf'), 'Scale-Setup-and-Daily-Use.pdf');
    }

    public function products(Request $request, PosController $pos, SettingsService $settings, RegisterService $registers)
    {
        $request->merge(['scale_only' => true]);

        return $pos->products($request, $settings, $registers);
    }

    public function quote(Request $request, ScaleService $service, SaleService $sales, RegisterService $registers)
    {
        if (Registers::enabled() && ! $registers->current(auth()->id())) {
            $service->fail('Open a register before weighing products.');
        }
        // Reuse the normal checkout line rules for all existing cart items.
        $lineRules = array_filter((new CheckoutRequest)->rules(), fn ($key) => str_starts_with($key, 'items.'), ARRAY_FILTER_USE_KEY);
        $data = $request->validate($lineRules + [
            'items' => ['present', 'array', 'max:299'],
            'product_id' => ['required', 'integer'], 'source' => ['required', 'in:SERIAL'],
            'weight' => ['required', 'numeric', 'gt:0', 'max:30000', 'decimal:0,3'],
            'weight_unit' => ['required', 'in:kg,g'],
            'stock_price' => ['required', 'numeric', 'min:0', 'max:9999999999999', 'decimal:0,2'],
            'expires_at' => ['nullable', 'date_format:Y-m-d'], 'stock_layer_id' => ['nullable', 'integer', 'min:1'],
            'expired_confirmed' => ['sometimes', 'boolean'],
            'use_default_discount' => ['required', 'boolean'], 'discount_type' => ['required', 'in:AMOUNT,PERCENT'],
            'discount_value' => ['required', 'numeric', 'min:0', 'max:999999999', 'decimal:0,2'],
        ]);
        $settings = Scale::settings();
        if (! $data['use_default_discount']) {
            abort_unless($settings['scale_discounts'] && $request->user()->hasPermission('pos.discount'), 403);
        }
        $mapping = ScaleProduct::with('product.unit')->where('product_id', $data['product_id'])->first();
        if (! $mapping || ! $mapping->product || $mapping->product->unit->short_name !== $mapping->mass_unit) {
            $service->fail('This scale product mapping is unavailable or its unit changed. Ask a manager to update it.');
        }
        $weight = (string) $data['weight'];
        $weightUnit = $data['weight_unit'];
        $measurement = $service->quantity($mapping, $weight, $weightUnit);
        $item = array_intersect_key($data, array_flip(['product_id', 'stock_price', 'stock_layer_id', 'expires_at', 'expired_confirmed', 'use_default_discount', 'discount_type', 'discount_value']));
        $item += ['unit_id' => $mapping->product->unit_id, 'quantity' => $measurement['quantity']];
        $quote = $sales->publicQuote($sales->quote(['items' => [...$data['items'], $item], 'payments' => []], $request->user()), $request->user());
        $line = $quote['items'][array_key_last($quote['items'])];

        return $measurement + ['item' => $item, 'line' => $line];
    }
}
