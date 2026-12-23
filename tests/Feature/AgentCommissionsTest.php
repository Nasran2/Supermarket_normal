<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\AgentCommissionEntry;
use App\Models\AgentSaleCommission;
use App\Models\PaymentMethod;
use App\Models\Permission;
use App\Models\Product;
use App\Models\Role;
use App\Models\Sale;
use App\Models\Unit;
use App\Models\User;
use App\Services\AgentCommissionService;
use App\Services\AgentPaymentService;
use App\Services\NoReceiptSalesReturnService;
use App\Services\RegisterService;
use App\Services\SaleRevisionService;
use App\Services\SaleService;
use App\Services\SalesReturnService;
use App\Services\SettingsService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class AgentCommissionsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Product $product;

    private int $cash;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        config(['features.agents' => true, 'features.customer_tax' => true]);
        $this->travelTo(now()->setDate(2026, 12, 20)->startOfDay());
        $this->admin = User::where('username', 'admin')->firstOrFail();
        $this->actingAs($this->admin);
        app(RegisterService::class)->open($this->admin->id, '10000');
        app(SettingsService::class)->put('customer_tax', ['vat_rate' => '18', 'vat_price_mode' => 'INCLUSIVE']);
        $this->cash = PaymentMethod::where('type', 'CASH')->value('id');
        $this->product = Product::create(['name' => 'Commission milk', 'sku' => 'COM-MILK', 'unit_id' => Unit::where('short_name', 'pcs')->value('id'), 'price' => '118', 'cost' => '40', 'stock' => '100', 'active' => true]);
    }

    private function agent(array $changes = []): Agent
    {
        return Agent::create(array_replace(['name' => 'Agent '.Str::random(5), 'commission_type' => 'PERCENT', 'commission_basis' => 'BILL', 'commission_value' => '10'], $changes));
    }

    private function input(array $agents, array $changes = []): array
    {
        return array_replace(['agent_ids' => array_map(fn ($a) => $a->id, $agents), 'items' => [['product_id' => $this->product->id, 'quantity' => '2']], 'payment_method_id' => $this->cash], $changes);
    }

    private function sale(array $agents, array $changes = []): Sale
    {
        $data = $this->input($agents, $changes);
        $service = app(SaleService::class);
        $q = $service->quote($data, $this->admin);

        return $service->complete($data + ['amount_paid' => $q['customer_payable'], 'checkout_token' => (string) Str::uuid(), 'quote_hash' => $q['quote_hash']], $this->admin);
    }

    private function returnData(Sale $sale, string $quantity = '1'): array
    {
        return ['token' => (string) Str::uuid(), 'reason' => 'Damaged', 'resolution' => 'MONEY', 'payment_method_id' => $this->cash, 'items' => [['sale_item_id' => $sale->items()->firstOrFail()->id, 'quantity' => $quantity, 'stock_action' => 'RESTOCK']]];
    }

    private function amount(Sale $sale, Agent $agent): string
    {
        return AgentSaleCommission::where('sale_id', $sale->id)->where('agent_id', $agent->id)->sole()->amount;
    }

    private function pay(Agent $agent, string $amount): void
    {
        app(AgentPaymentService::class)->record(['agent_id' => $agent->id, 'amount' => $amount, 'paid_on' => today()->toDateString(), 'request_token' => (string) Str::uuid()]);
    }

    public function test_multiple_agents_receive_their_own_bill_profit_and_fixed_commissions(): void
    {
        $bill = $this->agent();
        $profit = $this->agent(['commission_basis' => 'PROFIT', 'commission_value' => '20']);
        $fixed = $this->agent(['commission_type' => 'FIXED', 'commission_value' => '7.50']);
        $sale = $this->sale([$fixed, $profit, $bill]);
        $this->assertSame('236.00', $sale->sale_amount);
        $this->assertSame('23.60', $this->amount($sale, $bill));
        $this->assertSame('24.00', $this->amount($sale, $profit));
        $this->assertSame('7.50', $this->amount($sale, $fixed));
        $this->assertSame(3, $sale->agents()->count());
        $this->assertSame(1, $profit->sales()->count());
        $this->assertDatabaseCount('agent_commission_entries', 3);
        $this->get(route('sales.show', $sale))->assertOk()->assertSee($bill->name)->assertSee($profit->name)->assertSee($fixed->name);
    }

    public function test_customer_payment_fees_are_excluded_and_business_fees_reduce_profit_only(): void
    {
        $bill = $this->agent();
        $profit = $this->agent(['commission_basis' => 'PROFIT', 'commission_value' => '20']);
        $card = PaymentMethod::create(['name' => 'Commission card', 'code' => 'COM-CARD', 'type' => 'CARD', 'has_charge' => true, 'charge_type' => 'PERCENTAGE', 'charge_value' => '10', 'charge_bearer' => 'CUSTOMER', 'active' => true]);
        $sale = $this->sale([$bill, $profit], ['payment_method_id' => $card->id]);
        $this->assertSame('259.60', $sale->customer_payable);
        $this->assertSame('23.60', $this->amount($sale, $bill));
        $this->assertSame('24.00', $this->amount($sale, $profit));
        $card->update(['charge_bearer' => 'BUSINESS']);
        $sale = $this->sale([$bill, $profit], ['payment_method_id' => $card->id]);
        $this->assertSame('236.00', $sale->customer_payable);
        $this->assertSame('23.60', $this->amount($sale, $bill));
        $this->assertSame('19.28', $this->amount($sale, $profit));
    }

    public function test_discounts_and_tax_exclusive_prices_use_correct_bases_and_money_rounding(): void
    {
        app(SettingsService::class)->put('customer_tax', ['vat_price_mode' => 'EXCLUSIVE']);
        $this->product->update(['price' => '100']);
        $bill = $this->agent(['commission_value' => '12.34']);
        $profit = $this->agent(['commission_basis' => 'PROFIT', 'commission_value' => '12.34']);
        $sale = $this->sale([$bill, $profit], ['discount' => '20']);
        $this->assertSame('212.40', $sale->sale_amount);
        $this->assertSame('26.21', $this->amount($sale, $bill));
        $this->assertSame('12.34', $this->amount($sale, $profit));
    }

    public function test_loss_making_profit_basis_has_zero_commission_and_fixed_is_per_bill(): void
    {
        $this->product->update(['cost' => '200']);
        $profit = $this->agent(['commission_basis' => 'PROFIT']);
        $fixed = $this->agent(['commission_type' => 'FIXED', 'commission_value' => '9.99']);
        $sale = $this->sale([$profit, $fixed]);
        $this->assertSame('0.00', $this->amount($sale, $profit));
        $this->assertSame('9.99', $this->amount($sale, $fixed));
    }

    public function test_duplicate_checkout_and_allocation_create_one_commission_and_one_initial_entry_per_agent(): void
    {
        $agent = $this->agent();
        $data = $this->input([$agent]);
        $q = app(SaleService::class)->quote($data, $this->admin);
        $data += ['amount_paid' => $q['customer_payable'], 'checkout_token' => (string) Str::uuid(), 'quote_hash' => $q['quote_hash']];
        $sale = app(SaleService::class)->complete($data, $this->admin);
        $this->assertSame($sale->id, app(SaleService::class)->complete($data, $this->admin)->id);
        app(AgentCommissionService::class)->allocate($sale, $q['agent_snapshots'], $this->admin->id);
        $this->assertDatabaseCount('agent_sale_commissions', 1);
        $this->assertDatabaseCount('agent_commission_entries', 1);
    }

    public function test_setting_changes_apply_to_future_bills_and_stale_quotes_are_rejected(): void
    {
        $agent = $this->agent();
        $sale = $this->sale([$agent]);
        $data = $this->input([$agent]);
        $q = app(SaleService::class)->quote($data, $this->admin);
        $agent->update(['commission_value' => '15', 'commission_basis' => 'PROFIT']);
        try {
            app(SaleService::class)->complete($data + ['amount_paid' => $q['customer_payable'], 'checkout_token' => (string) Str::uuid(), 'quote_hash' => $q['quote_hash']], $this->admin);
            $this->fail('A changed agreement must invalidate the quote');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('payment', $e->errors());
        }
        $this->assertSame('23.60', $this->amount($sale, $agent));
        $new = $this->sale([$agent]);
        $this->assertSame('18.00', $this->amount($new, $agent));
        $this->assertSame('BILL', $sale->agentCommissions()->sole()->commission_basis);
        $this->assertDatabaseCount('sales', 2);
    }

    public function test_partial_and_full_returns_reverse_percent_and_fixed_commission_and_cancellation_restores_it(): void
    {
        $bill = $this->agent();
        $profit = $this->agent(['commission_basis' => 'PROFIT', 'commission_value' => '20']);
        $fixed = $this->agent(['commission_type' => 'FIXED', 'commission_value' => '7.50']);
        $sale = $this->sale([$bill, $profit, $fixed]);
        $service = app(SalesReturnService::class);
        $data = $this->returnData($sale);
        $first = $service->complete($sale, $data, $this->admin);
        $service->complete($sale, $data, $this->admin);
        $this->assertSame('11.80', $this->amount($sale, $bill));
        $this->assertSame('12.00', $this->amount($sale, $profit));
        $this->assertSame('7.50', $this->amount($sale, $fixed));
        $second = $service->complete($sale->fresh(), $this->returnData($sale), $this->admin);
        foreach ([$bill, $profit, $fixed] as $agent) {
            $this->assertSame('0.00', $this->amount($sale, $agent));
        }
        $service->cancel($second, 'Customer kept second item', $this->admin);
        $this->assertSame('11.80', $this->amount($sale, $bill));
        $this->assertSame('7.50', $this->amount($sale, $fixed));
        $service->cancel($first, 'Customer kept original item', $this->admin);
        $this->assertSame('23.60', $this->amount($sale, $bill));
        $this->assertSame('24.00', $this->amount($sale, $profit));
        $this->assertSame(15, AgentCommissionEntry::count());
    }

    public function test_sale_cancellation_keeps_payments_and_negative_credit_balance(): void
    {
        $agent = $this->agent();
        $sale = $this->sale([$agent]);
        $this->pay($agent, '30.00');
        app(SaleService::class)->void($sale, 'Cancelled by customer', $this->admin->id);
        $this->assertSame('0.00', $this->amount($sale, $agent));
        $this->get(route('agents.show', $agent))->assertOk()->assertViewHas('statement', fn ($s) => $s['earned'] === '0.00' && $s['paid'] === '30.00' && $s['balance'] === '-30.00')->assertSee('Advance / credit balance');
        $this->assertDatabaseCount('agent_payments', 1);
    }

    public function test_bill_edits_recalculate_using_saved_rates_and_preserve_assignment(): void
    {
        $agent = $this->agent();
        $sale = $this->sale([$agent]);
        $agent->update(['commission_value' => '50', 'commission_basis' => 'PROFIT']);
        $service = app(SaleRevisionService::class);
        $data = ['items' => [['product_id' => $this->product->id, 'quantity' => '3']], 'payments' => [['payment_method_id' => $this->cash, 'amount' => '354', 'amount_paid' => '354']], 'version' => $service->version($sale), 'checkout_token' => (string) Str::uuid()];
        $quote = $service->quote($sale, $data, $this->admin);
        $service->revise($sale, $data + ['quote_hash' => $quote['quote_hash']], $this->admin);
        $this->assertSame('35.40', $this->amount($sale, $agent));
        $this->assertSame('10.00', $sale->agentCommissions()->sole()->commission_value);
        $this->assertSame(1, $sale->agents()->count());
        $this->assertDatabaseCount('agent_commission_entries', 2);
    }

    public function test_date_filters_include_opening_balance_and_exclude_later_movements(): void
    {
        $agent = $this->agent();
        $sale = $this->sale([$agent]);
        $this->travelTo(now()->addDay());
        $this->pay($agent, '10.00');
        $this->travelTo(now()->addDay());
        app(SalesReturnService::class)->complete($sale, $this->returnData($sale), $this->admin);
        $this->get(route('agents.show', ['agent' => $agent, 'range' => 'custom', 'from' => '2026-12-21', 'to' => '2026-12-21']))->assertOk()->assertViewHas('statement', fn ($s) => $s['opening'] === '23.60' && $s['earned'] === '0.00' && $s['paid'] === '10.00' && $s['balance'] === '13.60');
        $this->get(route('agents.statement', $agent))->assertOk()->assertViewHas('statement', fn ($s) => $s['earned'] === '11.80' && $s['paid'] === '10.00' && $s['balance'] === '1.80');
        $this->getJson(route('agents.statement', ['agent' => $agent, 'from' => '2026-12-23', 'to' => '2026-12-20']))->assertUnprocessable();
    }

    public function test_assignment_validation_roles_feature_flags_and_private_snapshots(): void
    {
        $agent = $this->agent();
        $this->postJson(route('pos.quote'), $this->input([$agent]))->assertOk()->assertJsonMissingPath('agent_snapshots')->assertJsonMissingPath('agent_snapshot');
        foreach ([[$agent, $agent], [$this->agent(['active' => false])]] as $invalid) {
            $this->postJson(route('pos.quote'), $this->input($invalid))->assertUnprocessable();
        }
        $this->postJson(route('pos.quote'), $this->input([$agent], ['agent_id' => $agent->id]))->assertUnprocessable();
        $role = Role::create(['name' => 'Cashier without agent access']);
        $role->permissions()->attach(Permission::whereIn('name', ['pos.access', 'sales.create'])->pluck('id'));
        $this->flushSession();
        $this->actingAs(User::factory()->create(['role_id' => $role->id]));
        $this->postJson(route('pos.quote'), $this->input([$agent]))->assertUnprocessable();
        $this->get(route('agents.statement', $agent))->assertForbidden();
        config(['features.agents' => false]);
        $this->get(route('agents.statement', $agent))->assertNotFound();
        $this->postJson(route('pos.quote'), $this->input([$agent]))->assertUnprocessable();
    }

    public function test_existing_commissions_reconcile_when_ui_disabled_and_reappear_when_enabled(): void
    {
        $agent = $this->agent();
        $sale = $this->sale([$agent]);
        config(['features.agents' => false]);
        app(SalesReturnService::class)->complete($sale, $this->returnData($sale), $this->admin);
        $this->assertSame('11.80', $this->amount($sale, $agent));
        config(['features.agents' => true]);
        $this->get(route('agents.statement', $agent))->assertOk()->assertSee('11.80');
    }

    public function test_payment_only_staff_can_view_statement_without_access_to_restricted_bill_references(): void
    {
        $agent = $this->agent();
        $sale = $this->sale([$agent]);
        $role = Role::create(['name' => 'Agent accountant', 'sales_visibility' => 'OWN']);
        $role->permissions()->attach(Permission::where('name', 'agents.commission.view')->value('id'));
        $this->flushSession();
        $this->actingAs(User::factory()->create(['role_id' => $role->id]));
        $this->get(route('agents.statement', $agent))->assertOk()->assertSee('23.60')->assertSee('Bill reference restricted')->assertDontSee($sale->invoice);
        $this->get(route('agents.show', $agent))->assertForbidden();
    }

    public function test_legacy_referrals_are_preserved_without_guessing_historical_commission_rates(): void
    {
        $agent = $this->agent();
        $sale = $this->sale([]);
        $sale->update(['agent_id' => $agent->id]);
        $migration = require database_path('migrations/2026_12_23_000003_add_agent_sale_commissions.php');
        $migration->down();
        $migration->up();
        $this->assertDatabaseHas('agent_sale_commissions', ['sale_id' => $sale->id, 'agent_id' => $agent->id, 'commission_type' => null, 'allocated_at' => null]);
        $this->assertDatabaseCount('agent_commission_entries', 0);
        $this->assertSame('BILL', $agent->fresh()->commission_basis);
    }

    public function test_linked_no_receipt_returns_adjust_only_the_original_bill_and_cancel_restores_it(): void
    {
        app(SettingsService::class)->put('returns', ['no_receipt_cash_refund' => true]);
        $agent = $this->agent();
        $sale = $this->sale([$agent]);
        $data = ['return_type' => 'NO_RECEIPT', 'token' => (string) Str::uuid(), 'reason' => 'Damaged', 'resolution' => 'MONEY', 'payment_method_id' => $this->cash, 'items' => [['sale_item_id' => $sale->items()->first()->id, 'product_id' => $this->product->id, 'unit_id' => $this->product->unit_id, 'quantity' => '1', 'stock_action' => 'RESTOCK']]];
        $return = app(NoReceiptSalesReturnService::class)->complete($data, $this->admin);
        $this->assertSame('11.80', $this->amount($sale, $agent));
        app(NoReceiptSalesReturnService::class)->cancel($return, 'Cancelled linked return', $this->admin);
        $this->assertSame('23.60', $this->amount($sale, $agent));
    }

    public function test_fractional_return_quantities_do_not_prematurely_reverse_fixed_commission(): void
    {
        $unit = Unit::where('short_name', 'kg')->firstOrFail();
        $this->product->update(['unit_id' => $unit->id]);
        $agent = $this->agent(['commission_type' => 'FIXED', 'commission_value' => '2']);
        $sale = $this->sale([$agent], ['items' => [['product_id' => $this->product->id, 'quantity' => '0.010']]]);
        app(SalesReturnService::class)->complete($sale, $this->returnData($sale, '0.005'), $this->admin);
        $this->assertSame('2.00', $this->amount($sale, $agent));
        app(SalesReturnService::class)->complete($sale->fresh(), $this->returnData($sale, '0.005'), $this->admin);
        $this->assertSame('0.00', $this->amount($sale, $agent));
    }

    public function test_agent_basis_defaults_to_bill_and_validated_profile_changes_preserve_the_setting(): void
    {
        $data = ['name' => 'Basis agreement', 'commission_type' => 'PERCENT', 'commission_value' => '10'];
        $this->postJson(route('agents.store'), $data)->assertRedirect();
        $agent = Agent::sole();
        $this->assertSame('BILL', $agent->commission_basis);
        $this->putJson(route('agents.update', $agent), $data + ['commission_basis' => 'PROFIT'])->assertRedirect();
        $this->assertSame('PROFIT', $agent->fresh()->commission_basis);
        $this->putJson(route('agents.update', $agent), $data + ['commission_basis' => 'INVALID'])->assertUnprocessable()->assertJsonValidationErrors('commission_basis');
        $this->putJson(route('agents.update', $agent), $data)->assertRedirect();
        $this->assertSame('PROFIT', $agent->fresh()->commission_basis);
    }

    public function test_commission_storage_failure_rolls_back_the_sale_stock_and_all_allocations(): void
    {
        $agent = $this->agent();
        DB::unprepared("CREATE TRIGGER fail_agent_entry BEFORE INSERT ON agent_commission_entries BEGIN SELECT RAISE(ABORT, 'Commission write failed'); END;");
        try {
            $this->sale([$agent]);
            $this->fail('Commission write must fail');
        } catch (QueryException $e) {
            $this->assertStringContainsString('Commission write failed', $e->getMessage());
        }
        $this->assertDatabaseCount('sales', 0);
        $this->assertDatabaseCount('agent_sale_commissions', 0);
        $this->assertDatabaseCount('agent_commission_entries', 0);
        $this->assertSame('100.000', $this->product->fresh()->stock);
    }
}
