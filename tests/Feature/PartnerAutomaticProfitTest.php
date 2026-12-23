<?php

namespace Tests\Feature;

use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Partner;
use App\Models\Permission;
use App\Models\Register;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SaleReturn;
use App\Models\User;
use App\Services\PartnerLedgerService;
use App\Services\PartnerProfitService;
use App\Services\ProfitLossService;
use App\Services\SettingsService;
use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Tests\TestCase;

class PartnerAutomaticProfitTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Partner $partner;

    private Register $register;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-22 12:00:00'));
        $this->seed();
        config(['features.partners' => true]);
        $this->admin = User::whereHas('role', fn ($q) => $q->where('name', 'Administrator'))->firstOrFail();
        $this->actingAs($this->admin);
        app(SettingsService::class)->put('partners', ['partner_profit_sharing' => true]);
        $this->partner = Partner::create(['name' => 'Nasran', 'active' => true, 'profit_percentage' => '10.00']);
        $this->register = Register::create(['user_id' => $this->admin->id, 'opening_cash' => '0', 'opened_at' => now()]);
    }

    private function sale(string $date, string $revenue = '2560.00', string $cost = '1864.00', array $extra = []): Sale
    {
        return Sale::create(array_replace(['invoice' => 'AUTO-'.Str::uuid(), 'checkout_token' => Str::uuid(), 'user_id' => $this->admin->id, 'register_id' => $this->register->id, 'subtotal' => $revenue, 'discount' => '0', 'sale_amount' => $revenue, 'customer_payable' => $revenue, 'cost_total' => $cost, 'sold_at' => $date.' 12:00:00', 'status' => 'ACTIVE'], $extra));
    }

    private function start(string $date = '2026-12-01', string $rate = '10'): void
    {
        $this->postJson(route('partners.profit.percentages'), ['shares' => [$this->partner->id => $rate], 'start_date' => $date])->assertRedirect()->assertSessionHasNoErrors();
    }

    private function account(?string $through = null): array
    {
        return app(PartnerProfitService::class)->cumulative($through ?? today()->toDateString())['accounts'][$this->partner->id];
    }

    private function payment(array $extra = []): array
    {
        return array_replace(['kind' => 'PROFIT', 'partner_id' => $this->partner->id, 'amount' => '20.00', 'transaction_date' => '2026-12-22', 'request_token' => (string) Str::uuid()], $extra);
    }

    public function test_ten_percent_uses_net_profit_and_retains_ninety_percent_without_posting_rows(): void
    {
        $this->sale('2026-12-22');
        $this->sale('2026-12-22', '9000', '100', ['status' => 'VOIDED']);
        $this->start();
        $profit = app(PartnerProfitService::class)->period('2026-12-22', '2026-12-22');
        $this->assertSame('696.00', $profit['summary']['net']);
        $this->assertSame('69.60', $profit['accounts'][$this->partner->id]['automatic']);
        $this->assertSame('626.40', $profit['retained']);
        $this->assertSame('69.60', $this->partner->profitTotals()['balance']);
        $this->get(route('partners.profit.index', ['range' => 'today']))->assertOk()->assertSee('69.60')->assertSee('626.40');
        $this->get(route('partners.profit.index', ['range' => 'today']))->assertOk();
        $this->assertDatabaseCount('partner_profit_transactions', 0);
        $this->assertDatabaseCount('partner_profit_batches', 0);
    }

    public function test_returns_and_expenses_reduce_the_same_net_profit_used_by_the_report(): void
    {
        $sale = $this->sale('2026-12-20');
        SaleReturn::create(['sale_id' => $sale->id, 'register_id' => $this->register->id, 'user_id' => $this->admin->id, 'token' => Str::uuid(), 'reference' => 'RET-AUTO', 'reason' => 'Returned', 'amount' => '100', 'cost_total' => '60', 'verified_amount' => '100', 'historical_cost_total' => '60', 'due_reduction' => '0', 'refund_amount' => '100', 'returned_at' => '2026-12-21 13:00:00']);
        Expense::create(['expense_category_id' => ExpenseCategory::firstOrFail()->id, 'user_id' => $this->admin->id, 'type' => 'MANUAL', 'status' => 'ACTIVE', 'expense_date' => '2026-12-22', 'description' => 'Operating cost', 'amount' => '56']);
        $this->start();
        $expected = app(ProfitLossService::class)->calculate('2026-12-01', '2026-12-22');
        $this->assertSame('600.00', $expected['net']);
        $this->assertSame('60.00', $this->account()['automatic']);
        $this->assertSame('69.60', $this->account('2026-12-20')['automatic']);
        $this->assertSame('65.60', $this->account('2026-12-21')['automatic']);
    }

    public function test_percentage_edits_apply_tomorrow_and_do_not_rewrite_earlier_earnings(): void
    {
        $this->sale('2026-12-22');
        $this->start();
        $url = route('partners.profit.percentages');
        $this->postJson($url, ['shares' => [$this->partner->id => '20']])->assertRedirect();
        $this->postJson($url, ['shares' => [$this->partner->id => '25']])->assertRedirect();
        $this->postJson($url, ['shares' => [$this->partner->id => '20']])->assertRedirect();
        $this->assertSame('69.60', $this->account()['automatic']);
        $this->assertDatabaseHas('partner_profit_rates', ['partner_id' => $this->partner->id, 'effective_from' => '2026-12-23', 'percentage' => '20.00']);
        $this->postJson($url, ['shares' => [$this->partner->id => '30'], 'start_date' => '2026-12-01'])->assertUnprocessable();
        $this->travelTo(now()->addDay());
        $this->sale('2026-12-23');
        $this->assertSame('208.80', $this->account()['automatic']);
        $this->assertSame('69.60', $this->account('2026-12-22')['automatic']);
        $this->assertDatabaseCount('partner_profit_rates', 2);
    }

    public function test_losses_reduce_earnings_and_negative_balances_carry_forward(): void
    {
        $this->sale('2026-12-20', '100', '0');
        $this->sale('2026-12-21', '0', '150');
        $this->start();
        $this->assertSame('-5.00', $this->account()['balance']);
        $period = app(PartnerProfitService::class)->period('2026-12-21', '2026-12-21');
        $this->assertSame('-15.00', $period['accounts'][$this->partner->id]['automatic']);
        $this->assertSame('-135.00', $period['retained']);
        $this->postJson(route('partners.payments.store'), $this->payment(['amount' => '0.01']))->assertUnprocessable();
    }

    public function test_payments_and_signed_adjustments_use_the_automatic_balance_and_preserve_capital(): void
    {
        $this->sale('2026-12-22');
        $this->start();
        $payment = $this->payment();
        $this->postJson(route('partners.payments.store'), $payment)->assertRedirect();
        $this->postJson(route('partners.payments.store'), $payment)->assertRedirect();
        $adjustment = ['partner_id' => $this->partner->id, 'amount' => '-9.60', 'transaction_date' => '2026-12-22', 'reason' => 'Agreed correction', 'request_token' => (string) Str::uuid()];
        $url = route('partners.profit.adjust');
        $this->postJson($url, $adjustment)->assertRedirect();
        $this->postJson($url, $adjustment)->assertRedirect();
        $this->postJson($url, array_replace($adjustment, ['amount' => '1']))->assertUnprocessable();
        $this->assertSame('40.00', $this->account()['balance']);
        $this->assertSame('0.00', $this->partner->fresh()->capitalTotals()['balance']);
        $this->assertDatabaseCount('partner_profit_transactions', 1);
        $this->assertDatabaseCount('partner_profit_adjustments', 1);
        $this->assertDatabaseHas('audit_logs', ['action' => 'partners.profit.adjust']);
        $this->postJson(route('partners.payments.store'), $this->payment(['amount' => '40.01']))->assertUnprocessable();
        $this->postJson(route('partners.payments.store'), $this->payment(['amount' => '1', 'transaction_date' => '2026-12-21']))->assertUnprocessable();
        $this->get(route('partners.payments.index', ['kind' => 'PROFIT']))->assertOk()->assertViewHas('balances', fn ($rows) => $rows[$this->partner->id] === '40.00');
        $this->assertSame('696.00', app(ProfitLossService::class)->calculate('2026-12-22', '2026-12-22')['net']);
    }

    public function test_adjustments_require_a_nonzero_amount_reason_date_and_permission(): void
    {
        $data = ['partner_id' => $this->partner->id, 'amount' => '5', 'reason' => 'Correction', 'transaction_date' => '2026-12-22', 'request_token' => (string) Str::uuid()];
        foreach ([['amount' => '0.00'], ['amount' => '1.001'], ['reason' => ' '], ['transaction_date' => '2026-12-23']] as $change) {
            $this->postJson(route('partners.profit.adjust'), array_replace($data, $change))->assertUnprocessable();
        }
        $role = Role::create(['name' => 'Read profit only']);
        $role->permissions()->attach(Permission::where('name', 'partners.profit.view')->value('id'));
        $user = User::factory()->create(['role_id' => $role->id]);
        $this->withSession(['password_hash_web' => $user->getAuthPassword()])->actingAs($user);
        $this->postJson(route('partners.profit.adjust'), $data)->assertForbidden();
        $this->assertDatabaseCount('partner_profit_adjustments', 0);
    }

    public function test_quick_and_custom_filters_reconcile_opening_earnings_and_closing_balance(): void
    {
        $this->sale('2026-12-01', '100', '0');
        $this->sale('2026-12-21', '100', '0');
        $this->sale('2026-12-22', '100', '0');
        $this->start();
        foreach (['today' => ['2026-12-22', '10.00', '20.00'], 'yesterday' => ['2026-12-21', '10.00', '10.00'], 'last7' => ['2026-12-16', '20.00', '10.00'], 'month' => ['2026-12-01', '30.00', '0.00']] as $range => [$from, $earned, $opening]) {
            $this->get(route('partners.profit.index', ['range' => $range]))->assertOk()->assertViewHas('from', $from)->assertViewHas('accounts', fn ($rows) => $rows[$this->partner->id]['automatic'] === $earned && $rows[$this->partner->id]['opening'] === $opening);
        }
        $this->get(route('partners.profit.index', ['range' => 'custom', 'from' => '2026-12-21', 'to' => '2026-12-21']))->assertOk()->assertViewHas('overview', ['allocated' => '10.00', 'paid' => '0.00', 'balance' => '20.00']);
        $this->getJson(route('partners.profit.index', ['from' => '2026-12-22', 'to' => '2026-12-01']))->assertUnprocessable();
        $this->getJson(route('partners.profit.index', ['range' => 'custom', 'to' => '2026-12-23']))->assertUnprocessable();
    }

    public function test_previous_manual_periods_are_preserved_and_excluded_from_automatic_shares(): void
    {
        $this->sale('2026-12-01', '100', '0');
        $this->sale('2026-12-22', '100', '0');
        app(PartnerLedgerService::class)->allocate(['amount' => '100', 'transaction_date' => '2026-12-02', 'period_start' => '2026-12-01', 'period_end' => '2026-12-01', 'request_token' => (string) Str::uuid()]);
        $this->start();
        $this->assertSame('10.00', $this->account()['manual']);
        $this->assertSame('10.00', $this->account()['automatic']);
        $this->assertSame('20.00', $this->account()['balance']);
        $this->assertDatabaseCount('partner_profit_batches', 1);
    }

    public function test_rates_cannot_exceed_one_hundred_and_profile_edits_cannot_bypass_history(): void
    {
        $other = Partner::create(['name' => 'Other', 'active' => true, 'profit_percentage' => '0']);
        $this->postJson(route('partners.profit.percentages'), ['shares' => [$this->partner->id => '10', $other->id => '20'], 'start_date' => '2026-12-01'])->assertRedirect();
        $this->postJson(route('partners.profit.percentages'), ['shares' => [$this->partner->id => '90', $other->id => '20']])->assertUnprocessable();
        $this->putJson(route('partners.update', $this->partner), ['name' => 'Nasran', 'profit_percentage' => '90'])->assertUnprocessable();
        $this->assertSame('10.00', $this->partner->fresh()->profit_percentage);
        $this->putJson(route('partners.update', $this->partner), ['name' => 'Nasran', 'profit_percentage' => '15'])->assertRedirect();
        $this->assertDatabaseHas('partner_profit_rates', ['partner_id' => $this->partner->id, 'effective_from' => '2026-12-01', 'percentage' => '10.00']);
        $this->assertDatabaseHas('partner_profit_rates', ['partner_id' => $this->partner->id, 'effective_from' => '2026-12-23', 'percentage' => '15.00']);
    }

    public function test_deactivation_stops_future_earnings_but_keeps_past_earnings(): void
    {
        $this->sale('2026-12-22');
        $this->start();
        $this->post(route('partners.deactivate', $this->partner))->assertRedirect();
        $this->assertSame('69.60', $this->account()['automatic']);
        $this->travelTo(now()->addDay());
        $this->sale('2026-12-23');
        $this->assertSame('69.60', $this->account()['automatic']);
        $this->assertDatabaseHas('partner_profit_rates', ['partner_id' => $this->partner->id, 'effective_from' => '2026-12-23', 'percentage' => '0.00']);
    }

    public function test_partner_balances_do_not_depend_on_the_viewers_cashier_visibility(): void
    {
        $this->sale('2026-12-22');
        $this->start();
        $role = Role::create(['name' => 'Partner payments clerk', 'sales_visibility' => 'OWN']);
        $role->permissions()->attach(Permission::whereIn('name', ['partners.profit.view', 'partners.profit.pay'])->pluck('id'));
        $user = User::factory()->create(['role_id' => $role->id]);
        $this->withSession(['password_hash_web' => $user->getAuthPassword()])->actingAs($user);
        $this->assertSame('0.00', app(ProfitLossService::class)->calculate('2026-12-22', '2026-12-22')['net']);
        $this->assertSame('69.60', $this->account()['automatic']);
        $this->postJson(route('partners.payments.store'), $this->payment())->assertRedirect();
        $this->assertSame('49.60', $this->account()['balance']);
    }

    public function test_zero_percentages_are_valid_and_backdated_payouts_also_respect_todays_balance(): void
    {
        $this->sale('2026-12-20', '100', '0');
        $this->sale('2026-12-21', '0', '50');
        $this->start();
        $this->postJson(route('partners.payments.store'), $this->payment(['transaction_date' => '2026-12-20', 'amount' => '10']))->assertUnprocessable();
        $this->postJson(route('partners.profit.percentages'), ['shares' => [$this->partner->id => '0']])->assertRedirect();
        $this->assertSame('5.00', $this->account()['balance']);
        $this->travelTo(now()->addDay());
        $this->sale('2026-12-23', '100', '0');
        $this->assertSame('5.00', $this->account()['balance']);
        $this->assertDatabaseCount('partner_profit_transactions', 0);
    }

    public function test_cent_rounding_reconciles_full_and_filtered_periods_even_for_losses(): void
    {
        $this->start('2026-12-01', '33.33');
        $this->sale('2026-12-20', '0.02', '0');
        $this->sale('2026-12-21', '0.02', '0');
        $this->sale('2026-12-22', '0', '0.01');
        $service = app(PartnerProfitService::class);
        $full = $service->period('2026-12-20', '2026-12-22');
        $daily = collect(['2026-12-20', '2026-12-21', '2026-12-22'])->map(fn ($date) => $service->period($date, $date)['accounts'][$this->partner->id]['automatic']);
        $this->assertSame($full['accounts'][$this->partner->id]['automatic'], Money::sum($daily));
        $this->assertSame('0.03', Money::add($full['retained'], $full['accounts'][$this->partner->id]['automatic']));
        $this->assertSame('0.01', $this->account()['automatic']);
    }
}
