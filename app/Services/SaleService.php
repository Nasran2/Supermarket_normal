<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\Expense;
use App\Models\Product;
use App\Models\Register;
use App\Models\Sale;
use App\Models\SaleReturn;
use App\Models\SaleReturnItem;
use App\Models\Unit;
use App\Models\User;
use App\Support\Agents;
use App\Support\Audit;
use App\Support\BillLanguage;
use App\Support\Money;
use App\Support\Units;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SaleService
{
    public function __construct(private SettingsService $settings, private SplitPaymentService $payments, private StockService $stock, private RegisterService $registers) {}

    public function quote(array $data, User $user, bool $lock = false, ?Sale $editing = null, bool $historicalExchange = false, array $returnCredits = [], ?array $taxSettings = null, array $originalProductIds = [], array $originalNames = []): array
    {
        $agents = app(AgentSelectionService::class)->snapshots($data, $user, $lock);
        abort_if(count($data['payments'] ?? []) > 1 && ! $user->hasPermission('pos.split_payment'), 403);
        abort_if(! empty($data['allow_due']) && ! $user->hasPermission('pos.due_sale'), 403);
        $ids = array_column($data['items'], 'product_id');
        $products = Product::with(['unit', 'conversions.unit'])->whereIn('id', $ids)->orderBy('id');
        if ($lock) {
            $products->lockForUpdate();
        }
        $products = $products->get()->keyBy('id');
        if ($lock) {
            $units = Unit::whereIn('id', $products->pluck('unit_id')->merge($products->flatMap(fn ($p) => $p->conversions->pluck('unit_id')))->unique())->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            foreach ($products as $product) {
                $product->setRelation('unit', $units[$product->unit_id]);
                foreach ($product->conversions as $conversion) {
                    $conversion->setRelation('unit', $units[$conversion->unit_id]);
                }
            }
        }
        $originalProductIds = $editing?->items->pluck('product_id')->all() ?? $originalProductIds;
        $originalNames = $editing?->items->keyBy('product_id')->map(fn ($item) => ['name' => $item->name, 'name_ar' => $item->name_ar])->all() ?? $originalNames;
        $reserved = [];
        $lines = [];
        $subtotal = '0.00';
        $cost = '0.00';
        $lineDiscounts = '0.00';
        $manualDiscounts = '0.00';
        $discountBudget = '0.00';
        $referenceSubtotal = '0.00';
        foreach ($data['items'] as $item) {
            $p = $products->get($item['product_id']);
            if (! $p || ! $p->active || ! $p->unit->active || (! $p->available_for_pos && ! $historicalExchange && ! in_array($p->id, $originalProductIds, true))) {
                throw ValidationException::withMessages(['items' => 'One or more products are unavailable.']);
            }
            $q = (string) $item['quantity'];
            $units = app(ProductUnitService::class);
            $baseQuantity = $units->resolve($p, $item['unit_id'] ?? null, $q, historical: $historicalExchange)['base_stock_quantity'];
            $allocation = app(StockLayerService::class)->plan($p, $baseQuantity, isset($item['stock_price']) ? (string) $item['stock_price'] : null, $reserved, $lock, $editing, isset($item['stock_layer_id']) ? (int) $item['stock_layer_id'] : null, $returnCredits, $item['expires_at'] ?? null, (bool) ($item['expired_confirmed'] ?? false));
            $selected = $units->resolve($p, $item['unit_id'] ?? null, $q, $allocation['stock_price'], $historicalExchange);
            abort_if(! $historicalExchange && isset($item['unit_price']) && Money::compare($item['unit_price'], $selected['price']) !== 0 && ! $user->hasPermission('pos.override_price'), 403);
            $useDefault = (bool) ($item['use_default_discount'] ?? (! isset($item['discount_type']) && ! isset($item['discount_value'])));
            if ($useDefault) {
                $item['discount_type'] = $p->default_discount_type === 'PERCENT' ? 'PERCENT' : 'AMOUNT';
                $item['discount_value'] = $this->settings->get('allow_discount', true) && $p->default_discount_type !== 'NONE' ? $p->default_discount_value : '0.00';
                if ($item['discount_type'] === 'AMOUNT') {
                    $lineAmount = Money::mul((string) ($item['unit_price'] ?? $selected['price']), $q);
                    if (Money::compare($item['discount_value'], $lineAmount) > 0) {
                        $item['discount_value'] = $lineAmount;
                    }
                }
            }
            $adjustment = app(SaleLineService::class)->calculate($item, $selected['price']);
            $catalogTotal = Money::mul($selected['price'], $q);
            $priceReduction = Money::sub($catalogTotal, $adjustment['line_subtotal']);
            $discountBudget = Money::add($discountBudget, Money::add(Money::compare($priceReduction, 0) > 0 ? $priceReduction : '0', ($useDefault ? '0.00' : $adjustment['line_discount'])));
            $referenceSubtotal = Money::add($referenceSubtotal, Money::compare($catalogTotal, $adjustment['line_subtotal']) > 0 ? $catalogTotal : $adjustment['line_subtotal']);
            $lineDiscounts = Money::add($lineDiscounts, $adjustment['line_discount']);
            if (! $useDefault) {
                $manualDiscounts = Money::add($manualDiscounts, $adjustment['line_discount']);
            }
            $subtotal = Money::add($subtotal, $adjustment['line_subtotal']);
            $cost = Money::add($cost, $allocation['cogs_total']);
            $lines[] = ['track_stock' => $p->track_stock, 'use_default_discount' => $useDefault, 'product_id' => $p->id, 'name' => $originalNames[$p->id]['name'] ?? $p->name, 'name_ar' => array_key_exists($p->id, $originalNames) ? $originalNames[$p->id]['name_ar'] : (BillLanguage::enabled() && $p->arabic_enabled ? $p->name_ar : null), 'sku' => $p->sku, 'unit' => $selected['short_name'], 'unit_id' => $selected['id'], 'base_quantity' => $baseQuantity, 'base_cost' => ($allocation['base_cost'] ?? $allocation['allocations'][0]['cost_price']), 'quantity' => Money::quantity('0', $q), 'cost' => $units->rate(($allocation['base_cost'] ?? $allocation['allocations'][0]['cost_price']), $selected['base_quantity'], $selected['converted_quantity'])] + $adjustment + $allocation;
        }
        $invoiceDiscount = app(SaleLineService::class)->billDiscount($data, Money::sub($subtotal, $lineDiscounts));
        $discount = Money::add($lineDiscounts, $invoiceDiscount);
        abort_if(! $historicalExchange && Money::compare(Money::add($manualDiscounts, $invoiceDiscount), 0) > 0 && ! $user->hasPermission('pos.discount'), 403);
        $discountBudget = Money::add($discountBudget, $invoiceDiscount);
        if (! $historicalExchange && Money::compare($discountBudget, 0) > 0) {
            if (! $this->settings->get('allow_discount', true)) {
                throw ValidationException::withMessages(['discount' => 'Discounts and price reductions are disabled.']);
            }
            $limit = $user->hasPermission('settings.pos') ? '100' : (string) $this->settings->get('max_discount_percent', 10);
            if (Money::compare($discountBudget, Money::percent($referenceSubtotal, $limit)) > 0) {
                throw ValidationException::withMessages(['discount' => 'Discounts and price reductions exceed your allowed '.$limit.'%.']);
            }
        }
        if (Money::compare($discount, $subtotal) > 0) {
            throw ValidationException::withMessages(['discount' => 'Discount cannot exceed subtotal.']);
        }
        $amount = Money::sub($subtotal, $discount);
        $tax = app(TaxInvoiceService::class)->calculate($amount, $taxSettings ?? $editing?->tax);
        $amount = $tax['total'] ?? $amount;
        $charge = $this->payments->quote($data, $amount, $lock);
        foreach ([$subtotal, $cost, $charge['customer_payable'], $charge['processing_charge']] as $total) {
            if (Money::compare($total, '9999999999999.99') > 0) {
                throw ValidationException::withMessages(['items' => 'The order total exceeds the supported range.']);
            }
        }
        $quote = ['tax' => $tax, 'items' => $lines, 'subtotal' => $subtotal, 'discount' => $discount, 'line_discounts' => $lineDiscounts, 'invoice_discount' => $invoiceDiscount, 'sale_amount' => $amount, 'cost_total' => $cost] + $charge;
        if (Agents::enabled()) {
            $quote['agent_snapshot'] = $agents[0] ?? null;
            $quote['agent_snapshots'] = $agents;
        }
        $quote['quote_hash'] = hash_hmac('sha256', json_encode($quote), config('app.key'));

        return $quote;
    }

    public function publicQuote(array $quote, User $user): array
    {
        unset($quote['agent_snapshot'], $quote['agent_snapshots']);
        if (! $user->hasPermission('products.view_cost')) {
            unset($quote['cost_total']);
            foreach ($quote['items'] as &$item) {
                unset($item['cost'], $item['base_cost'], $item['cogs_total'], $item['allocations']);
            }
        }

        return Units::payload($quote);
    }

    public function complete(array $data, User $user): Sale
    {
        abort_if(! empty($data['allow_due']) && ! $user->hasPermission('pos.due_sale'), 403);

        return DB::transaction(function () use ($data, $user) {
            $register = $this->registers->forTransactions($user->id, true);
            if (! $register) {
                throw ValidationException::withMessages(['register' => 'Open your register before selling.']);
            }
            $existing = Sale::where('checkout_token', $data['checkout_token'])->first();
            if ($existing) {
                abort_unless($existing->user_id === $user->id, 403);

                return $existing;
            }
            if (! empty($data['allow_due'])) {
                $customer = Customer::whereKey($data['customer_id'] ?? null)->where('active', true)->lockForUpdate()->first();
                if (! $customer) {
                    throw ValidationException::withMessages(['customer_id' => 'Select or add an active customer before completing a sale with due.']);
                }
            }
            $quote = $this->quote($data, $user, true);
            if (! hash_equals($quote['quote_hash'], $data['quote_hash'])) {
                throw ValidationException::withMessages(['payment' => 'The order or payment rule changed. Review payment again.']);
            }
            $payments = $this->payments->settle($data, $quote);
            $soldAt = now();
            $invoice = app(DocumentNumberService::class)->next('SALE', $soldAt);
            $sale = Sale::create([...(Agents::enabled() ? ['agent_id' => $quote['agent_snapshot']['id'] ?? null] : []), 'tax' => $quote['tax'] ?? null, 'invoice' => $invoice, 'checkout_token' => $data['checkout_token'], 'user_id' => $user->id, 'register_id' => $register->id, 'customer_id' => $data['customer_id'] ?? null, 'sold_at' => $soldAt, 'subtotal' => $quote['subtotal'], 'discount' => $quote['discount'], 'sale_amount' => $quote['sale_amount'], 'processing_charge' => $quote['processing_charge'], 'customer_payable' => $quote['customer_payable'], 'cost_total' => $quote['cost_total'], 'notes' => $data['notes'] ?? null]);
            foreach ($quote['items'] as $line) {
                $item = $sale->items()->create(array_diff_key($line, ['allocations' => true]));
                $p = Product::findOrFail($line['product_id']);
                app(StockLayerService::class)->consume($p, $item, $line['allocations'], 'SALE', $invoice, $user->id);
            }
            foreach ($payments as $part) {
                if ($part['method_type'] === 'CHEQUE') {
                    app(ChequeService::class)->receiveForSale($sale, $part['cheques'], $user->id);

                    continue;
                }
                $payment = $sale->payments()->create([
                    'payment_method_id' => $part['payment_method_id'], 'payment_charge_rule_id' => $part['rule_id'],
                    'method_name' => $part['method_name'], 'method_type' => $part['method_type'], 'rule_name' => $part['rule_name'],
                    'charge_type' => $part['charge_type'], 'charge_value' => $part['charge_value'], 'charge_bearer' => $part['charge_bearer'],
                    'sale_amount' => $part['sale_amount'], 'processing_charge' => $part['processing_charge'],
                    'customer_payable' => $part['customer_payable'], 'amount_paid' => $part['amount_paid'],
                    'change' => $part['change'], 'reference' => $part['reference'],
                ]);
                app(PaymentChargeService::class)->createProcessingExpense($payment);
            }
            app(AgentCommissionService::class)->allocate($sale, $quote['agent_snapshots'] ?? [], $user->id);
            Audit::record('sale.complete', $sale, [], $quote);

            return $sale->fresh();
        }, 3);
    }

    /** An exchange uses the same quote and stock consumer as POS; credit is a ledger allocation, never a cash payment. */
    public function exchange(array $quote, ?int $customerId, User $user, string $token, string $reference): Sale
    {
        $register = $this->registers->forTransactions($user->id, true);
        if (! $register) {
            throw ValidationException::withMessages(['register' => 'Open your register before issuing replacement products.']);
        }
        $soldAt = now();
        $sale = Sale::create(['tax' => $quote['tax'] ?? null, 'invoice' => app(DocumentNumberService::class)->next('SALE', $soldAt), 'checkout_token' => $token, 'user_id' => $user->id, 'customer_id' => $customerId, 'register_id' => $register->id, 'subtotal' => $quote['subtotal'], 'discount' => $quote['discount'], 'sale_amount' => $quote['sale_amount'], 'processing_charge' => '0.00', 'customer_payable' => $quote['sale_amount'], 'cost_total' => $quote['cost_total'], 'sold_at' => $soldAt, 'notes' => 'Exchange for '.$reference]);
        foreach ($quote['items'] as $line) {
            $item = $sale->items()->create(array_diff_key($line, ['allocations' => true]));
            $product = Product::findOrFail($line['product_id']);
            app(StockLayerService::class)->consume($product, $item, $line['allocations'], 'SALE', $sale->invoice, $user->id);
        }
        Audit::record('sale.exchange', $sale, [], ['return' => $reference, 'quote' => $quote]);

        return $sale;
    }

    public function void(Sale $sale, string $reason, int $userId): void
    {
        DB::transaction(function () use ($sale, $reason, $userId) {
            $r = Register::whereKey($sale->register_id)->lockForUpdate()->firstOrFail();
            if (SaleReturn::where('replacement_sale_id', $sale->id)->exists()) {
                throw ValidationException::withMessages(['reason' => 'Cancel the linked return to reverse an exchange sale.']);
            }
            $isAdmin = User::find($userId)?->isAdministrator();
            if ($r->closed_at && ! $isAdmin) {
                throw ValidationException::withMessages(['reason' => 'This register is closed. Completed register records cannot be changed (unless administrator).']);
            }
            $sale = Sale::whereKey($sale->id)->lockForUpdate()->firstOrFail();
            app(ChequeService::class)->assertDocumentSafe($sale);
            if ($sale->status !== 'ACTIVE') {
                throw ValidationException::withMessages(['reason' => 'This sale has already been voided.']);
            }
            if (($sale->returns()->exists() || SaleReturnItem::whereIn('sale_item_id', $sale->items()->select('id'))->exists()) || $sale->collections()->exists()) {
                throw ValidationException::withMessages(['reason' => 'This invoice has returns or due collections. Use item returns for corrections; it cannot be deleted or voided again.']);
            }
            $items = $sale->items()->orderBy('product_id')->get();
            foreach ($items as $item) {
                $p = Product::whereKey($item->product_id)->lockForUpdate()->firstOrFail();
                app(StockLayerService::class)->restore($p, $item, $item->base_quantity ?? $item->quantity, 'SALE VOID', $sale->invoice, $userId);
            }
            Expense::where('sale_id', $sale->id)->where('type', 'AUTOMATIC')->update(['status' => 'REVERSED']);
            $sale->update(['status' => 'VOIDED', 'voided_by' => $userId, 'voided_at' => now(), 'void_reason' => $reason]);
            app(AgentCommissionService::class)->reconcile($sale, 'void', 'Sale cancelled', $userId);
            Audit::record('sale.void', $sale, [], ['reason' => $reason]);
        }, 3);
    }
}
