<?php

namespace Tests\Feature;

use App\Models\Partner;
use App\Models\PartnerProfitTransaction;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\DeveloperAccess;
use App\Services\PartnerLedgerService;
use App\Services\SettingsService;
use App\Support\Money;
use App\Support\Partners;
use App\Support\Permissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class PartnersModuleTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        config(['features.partners' => true]);
        $this->admin = User::factory()->create(['role_id' => Role::where('name', 'Administrator')->value('id')]);
        $this->actingAs($this->admin);
    }

    private function partner(array $data = []): Partner
    {
        return Partner::create(array_replace(['name' => 'Partner A', 'active' => true, 'profit_percentage' => '100.00'], $data));
    }

    private function entry(array $data = []): array
    {
        return array_replace(['transaction_date' => '2026-01-31', 'amount' => '100.00', 'request_token' => (string) Str::uuid(), 'notes' => 'Test entry'], $data);
    }

    private function capital(Partner $partner, array $data = [])
    {
        return $this->postJson(route('partners.capital.store'), $this->entry(['partner_id' => $partner->id, 'type' => 'INVESTMENT'] + $data));
    }

    private function enableProfit(): void
    {
        $this->put(route('settings.update', 'partners'), ['partner_profit_sharing' => '1'])->assertRedirect()->assertSessionHasNoErrors();
    }

    private function allocation(array $data = [])
    {
        return $this->postJson(route('partners.profit.allocate'), $this->entry(array_replace(['period_start' => '2026-01-01', 'period_end' => '2026-01-31'], $data)));
    }

    public static function flagValues(): array
    {
        return [['true', true], ['false', false], [null, false], ['invalid', false], ['1', false], ['yes', false], ['TRUE', false], ['', false]];
    }

    #[DataProvider('flagValues')]
    public function test_environment_flag_is_strict(?string $value, bool $expected): void
    {
        // A separate process avoids Laravel's immutable test environment repository.
        $process = new Process([
            PHP_BINARY, '-r',
            'require "vendor/autoload.php"; $features = require "config/features.php"; echo json_encode($features["partners"]);',
        ], base_path(), ['PARTNER' => $value ?? false]);
        $process->mustRun();
        $this->assertSame($expected, json_decode($process->getOutput(), true));
    }

    public static function switchStates(): array
    {
        return [[false, false], [false, true], [true, false], [true, true]];
    }

    #[DataProvider('switchStates')]
    public function test_switch_state_matrix(bool $module, bool $profit): void
    {
        app(SettingsService::class)->put('partners', ['partner_profit_sharing' => $profit]);
        config(['features.partners' => $module]);
        $this->assertSame($module && $profit, Partners::profitSharing());
        $this->getJson(route('partners.index'))->assertStatus($module ? 200 : 404);
        $this->getJson(route('partners.capital.index'))->assertStatus($module ? 200 : 404);
        $this->getJson(route('partners.profit.index'))->assertStatus($module && $profit ? 200 : 404);
        $this->getJson(route('settings.edit', 'partners'))->assertStatus($module ? 200 : 404);
        $overview = $this->get(route('settings.index'))->assertOk();
        if ($module) {
            $overview->assertSee('href="'.route('settings.edit', 'partners').'"', false);
        } else {
            $overview->assertDontSee('href="'.route('settings.edit', 'partners').'"', false);
        }
    }

    public function test_disabled_module_blocks_all_routes_and_hides_navigation_settings_and_permissions(): void
    {
        $partner = $this->partner();
        $this->enableProfit();
        config(['features.partners' => false]);
        foreach (['partners.index', 'partners.create', 'partners.capital.index', 'partners.profit.index'] as $route) {
            $this->getJson(route($route))->assertNotFound();
        }
        foreach (['partners.show', 'partners.edit'] as $route) {
            $this->getJson(route($route, $partner))->assertNotFound();
        }
        foreach (['partners.store', 'partners.capital.store', 'partners.profit.allocate', 'partners.profit.payout'] as $route) {
            $this->postJson(route($route), [])->assertNotFound();
        }
        $this->putJson(route('partners.update', $partner), [])->assertNotFound();
        $this->postJson(route('partners.deactivate', $partner), [])->assertNotFound();
        $this->getJson(route('settings.edit', 'partners'))->assertNotFound();
        $this->putJson(route('settings.update', 'partners'), ['partner_profit_sharing' => 0])->assertNotFound();
        $this->get(route('settings.index'))->assertOk()->assertDontSee('href="'.route('partners.index').'"', false)->assertDontSee('href="'.route('settings.edit', 'partners').'"', false);
        $this->assertFalse($this->admin->hasPermission('partners.view'));
        $this->assertFalse(Partners::profitSharing());
        $this->assertEmpty(array_filter(array_keys(Permissions::visible()), fn ($p) => str_starts_with($p, 'partners.')));
        $this->assertDatabaseCount('partners', 1);
        $this->assertTrue(app(SettingsService::class)->get('partner_profit_sharing'));
    }

    public function test_disabled_module_returns_404_even_for_guests(): void
    {
        auth()->logout();
        config(['features.partners' => false]);
        $this->getJson('/partners')->assertNotFound();
        $this->postJson('/partners/capital', [])->assertNotFound();
    }

    public function test_partner_crud_and_deactivation_preserve_capital(): void
    {
        $this->post(route('partners.store'), ['name' => 'Owner', 'phone' => '0771234567', 'email' => 'owner@example.test', 'address' => 'Shop street', 'notes' => 'Founding partner'])->assertRedirect()->assertSessionHasNoErrors();
        $partner = Partner::sole();
        $this->get(route('partners.index'))->assertOk()->assertSee('Owner');
        $this->get(route('partners.create'))->assertOk();
        $this->get(route('partners.edit', $partner))->assertOk();
        $this->capital($partner)->assertRedirect();
        $this->put(route('partners.update', $partner), ['name' => 'Updated owner', 'notes' => 'Updated notes'])->assertRedirect()->assertSessionHasNoErrors();
        $this->get(route('partners.show', $partner))->assertOk()->assertSee('Updated owner')->assertSee('100.00');
        $this->post(route('partners.deactivate', $partner))->assertRedirect();
        $this->assertFalse($partner->fresh()->active);
        $this->assertDatabaseCount('partner_capital_transactions', 1);
        $this->capital($partner)->assertUnprocessable()->assertJsonValidationErrors('partner_id');
        $this->put(route('partners.update', $partner), ['name' => 'Reactivated', 'active' => 1])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertTrue($partner->fresh()->active);
        $this->assertDatabaseHas('audit_logs', ['action' => 'partners.deactivate']);
    }

    public function test_capital_decimal_balances_filters_and_duplicate_submissions(): void
    {
        $partner = $this->partner();
        $other = $this->partner(['name' => 'Other']);
        $this->capital($partner, ['amount' => '0.10'])->assertRedirect();
        $this->capital($partner, ['amount' => '0.20'])->assertRedirect();
        $input = $this->entry(['partner_id' => $partner->id, 'type' => 'WITHDRAWAL', 'amount' => '0.07', 'transaction_date' => '2026-02-01']);
        $this->postJson(route('partners.capital.store'), $input)->assertRedirect();
        $this->postJson(route('partners.capital.store'), $input)->assertRedirect();
        $this->postJson(route('partners.capital.store'), array_replace($input, ['amount' => '0.08']))->assertUnprocessable();
        $this->capital($other, ['amount' => '200'])->assertRedirect();
        $this->assertSame(['investments' => '0.30', 'withdrawals' => '0.07', 'balance' => '0.23'], $partner->fresh()->capitalTotals());
        $this->assertDatabaseCount('partner_capital_transactions', 4);
        $this->get(route('partners.capital.index', ['partner_id' => $partner->id, 'from' => '2026-02-01', 'to' => '2026-02-01']))->assertOk()->assertViewHas('rows', fn ($rows) => $rows->total() === 1)->assertViewHas('totals', ['incoming' => '0.00', 'outgoing' => '0.07']);
        foreach (['from', 'to'] as $bound) {
            $this->get(route('partners.capital.index', [$bound => '2026-02-01']))->assertOk();
        }
        $this->getJson(route('partners.capital.index', ['from' => '2026-02-02', 'to' => '2026-02-01']))->assertUnprocessable();
    }

    public function test_invalid_amounts_dates_types_and_historical_overdrafts_are_rejected(): void
    {
        $partner = $this->partner();
        foreach (['0', '-1', '0.001', '1e2', '999999999999999.00', 'NaN', '1.234'] as $amount) {
            $this->capital($partner, ['amount' => $amount])->assertUnprocessable()->assertJsonValidationErrors('amount');
        }
        $this->capital($partner, ['transaction_date' => 'invalid'])->assertUnprocessable();
        $this->capital($partner, ['transaction_date' => today()->addDay()->toDateString()])->assertUnprocessable();
        $this->postJson(route('partners.capital.store'), $this->entry(['partner_id' => $partner->id, 'type' => 'PAYOUT']))->assertUnprocessable();
        $this->capital($partner, ['amount' => '50', 'transaction_date' => '2026-02-01'])->assertRedirect();
        $this->postJson(route('partners.capital.store'), $this->entry(['partner_id' => $partner->id, 'type' => 'WITHDRAWAL', 'amount' => '10', 'transaction_date' => '2026-01-01']))->assertUnprocessable();
        $this->postJson(route('partners.capital.store'), $this->entry(['partner_id' => $partner->id, 'type' => 'WITHDRAWAL', 'amount' => '50.01', 'transaction_date' => '2026-02-01']))->assertUnprocessable();
        $this->assertDatabaseCount('partner_capital_transactions', 1);
    }

    public function test_profit_switch_persists_and_hides_disables_and_restores_profit_without_affecting_capital(): void
    {
        $partner = $this->partner();
        $this->get(route('partners.index'))->assertOk()->assertDontSee('href="'.route('partners.profit.index').'"', false);
        $this->getJson(route('partners.profit.index'))->assertNotFound();
        $this->postJson(route('partners.profit.allocate'), [])->assertNotFound();
        $this->postJson(route('partners.profit.payout'), [])->assertNotFound();
        $this->putJson(route('partners.update', $partner), ['name' => 'Owner', 'profit_percentage' => '50'])->assertUnprocessable();
        $this->enableProfit();
        $this->assertDatabaseHas('settings', ['key' => 'partner_profit_sharing', 'value' => 'true']);
        $this->allocation()->assertRedirect();
        $this->get(route('partners.profit.index'))->assertOk()->assertSee('Allocate profit');
        $this->put(route('settings.update', 'partners'), ['partner_profit_sharing' => 0])->assertRedirect();
        $this->getJson(route('partners.profit.index'))->assertNotFound();
        $this->postJson(route('partners.profit.allocate'), [])->assertNotFound();
        $this->postJson(route('partners.profit.payout'), [])->assertNotFound();
        $this->get(route('partners.show', $partner))->assertOk()->assertDontSee('Profit allocated');
        $this->get(route('partners.edit', $partner))->assertOk()->assertDontSee('name="profit_percentage"', false);
        $this->capital($partner)->assertRedirect();
        $this->put(route('partners.update', $partner), ['name' => 'Still active'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('100.00', $partner->fresh()->profit_percentage);
        $this->assertDatabaseCount('partner_profit_transactions', 1);
        $this->enableProfit();
        $this->get(route('partners.show', $partner))->assertOk()->assertSee('Profit allocated')->assertSee('100.00');
    }

    public function test_custom_allocations_snapshots_rounding_and_payouts_are_separate_from_capital(): void
    {
        $this->enableProfit();
        $a = $this->partner(['profit_percentage' => '33.33']);
        $b = $this->partner(['name' => 'B', 'profit_percentage' => '33.33']);
        $c = $this->partner(['name' => 'C', 'profit_percentage' => '33.34']);
        $inactive = $this->partner(['name' => 'Inactive', 'active' => false, 'profit_percentage' => 100]);
        $this->capital($a, ['amount' => '1000'])->assertRedirect();
        $input = $this->entry(['period_start' => '2026-01-01', 'period_end' => '2026-01-31', 'amount' => '100.00']);
        $this->postJson(route('partners.profit.allocate'), $input)->assertRedirect();
        $this->postJson(route('partners.profit.allocate'), $input)->assertRedirect();
        $this->assertDatabaseCount('partner_profit_batches', 1);
        $this->assertSame('33.33', $a->fresh()->profitTotals()['allocated']);
        $this->assertSame('33.34', $c->fresh()->profitTotals()['allocated']);
        $this->assertSame('0.00', $inactive->fresh()->profitTotals()['allocated']);
        $payout = $this->entry(['partner_id' => $a->id, 'amount' => '10.01']);
        $this->postJson(route('partners.profit.payout'), $payout)->assertRedirect();
        $this->postJson(route('partners.profit.payout'), $payout)->assertRedirect();
        $this->assertSame('23.32', $a->fresh()->profitTotals()['balance']);
        $this->assertSame('1000.00', $a->fresh()->capitalTotals()['balance']);
        $this->postJson(route('partners.capital.store'), $this->entry(['partner_id' => $a->id, 'type' => 'WITHDRAWAL', 'amount' => '100']))->assertRedirect();
        $this->assertSame('23.32', $a->fresh()->profitTotals()['balance']);
        $this->assertSame('900.00', $a->fresh()->capitalTotals()['balance']);
        $this->put(route('partners.update', $a), ['name' => 'New percentage', 'profit_percentage' => '20'])->assertRedirect();
        $this->assertSame('33.33', PartnerProfitTransaction::where('partner_id', $a->id)->where('type', 'ALLOCATION')->sole()->percentage);
        $this->postJson(route('partners.profit.payout'), $this->entry(['partner_id' => $a->id, 'amount' => '23.33']))->assertUnprocessable();
        $this->postJson(route('partners.profit.payout'), $this->entry(['partner_id' => $b->id, 'amount' => '1', 'transaction_date' => '2026-01-01']))->assertUnprocessable();
        $this->get(route('partners.profit.index', ['partner_id' => $a->id, 'type' => 'PAYOUT']))->assertOk()->assertViewHas('rows', fn ($rows) => $rows->total() === 1);
        $this->assertDatabaseCount('expenses', 0);
        $this->assertDatabaseCount('register_movements', 0);
        $this->assertDatabaseHas('audit_logs', ['action' => 'partners.profit.pay']);
    }

    public function test_allocation_requires_100_percent_valid_periods_and_nonoverlapping_batches(): void
    {
        $this->enableProfit();
        $partner = $this->partner(['profit_percentage' => '99.99']);
        $this->allocation()->assertUnprocessable();
        $this->assertDatabaseCount('partner_profit_batches', 0);
        $partner->update(['profit_percentage' => '100']);
        $this->allocation(['period_start' => '2026-02-01'])->assertUnprocessable();
        $this->allocation(['period_end' => '2026-02-01'])->assertUnprocessable();
        $this->allocation()->assertRedirect();
        $this->allocation()->assertUnprocessable();
        $this->allocation(['period_start' => '2026-01-31', 'period_end' => '2026-02-01', 'transaction_date' => '2026-02-01'])->assertUnprocessable();
        $this->allocation(['period_start' => '2026-02-01', 'period_end' => '2026-02-28', 'transaction_date' => '2026-02-28'])->assertRedirect();
        $this->assertDatabaseCount('partner_profit_batches', 2);
    }

    public function test_largest_remainder_distribution_keeps_every_cent(): void
    {
        $this->enableProfit();
        $a = $this->partner(['profit_percentage' => '33.33']);
        $b = $this->partner(['profit_percentage' => '33.33']);
        $c = $this->partner(['profit_percentage' => '33.34']);
        $this->allocation(['amount' => '0.02'])->assertRedirect();
        $this->assertSame('0.01', $a->fresh()->profitTotals()['allocated']);
        $this->assertSame('0.00', $b->fresh()->profitTotals()['allocated']);
        $this->assertSame('0.01', $c->fresh()->profitTotals()['allocated']);
        $this->assertSame('0.02', Money::sum(PartnerProfitTransaction::all()->pluck('amount')));
    }

    public function test_granular_permissions_and_developer_controls_are_enforced(): void
    {
        $this->enableProfit();
        $partner = $this->partner();
        $role = Role::create(['name' => 'Partner viewer']);
        $role->permissions()->attach(Permission::where('name', 'partners.view')->value('id'));
        $user = User::factory()->create(['role_id' => $role->id]);
        $this->actingAs($user);
        $this->get(route('partners.index'))->assertOk();
        $this->get(route('partners.show', $partner))->assertOk()->assertDontSee('Profit allocated');
        $this->getJson(route('partners.edit', $partner))->assertForbidden();
        $this->postJson(route('partners.store'), ['name' => 'Denied'])->assertForbidden();
        $this->postJson(route('partners.deactivate', $partner))->assertForbidden();
        $this->postJson(route('partners.capital.store'), [])->assertForbidden();
        $this->postJson(route('partners.profit.allocate'), [])->assertForbidden();
        $this->postJson(route('partners.profit.payout'), [])->assertForbidden();
        $this->putJson(route('settings.update', 'partners'), ['partner_profit_sharing' => 0])->assertForbidden();
        $this->actingAs($this->admin);
        app(DeveloperAccess::class)->save(array_values(array_diff(array_keys(DeveloperAccess::catalog()), ['module:partners'])));
        $this->get(route('partners.index'))->assertForbidden();
    }

    public function test_disabled_flags_hide_partner_audit_records_in_reports(): void
    {
        $partner = $this->partner();
        $this->capital($partner)->assertRedirect();
        $this->enableProfit();
        $this->allocation()->assertRedirect();
        $params = ['report' => 'audit', 'from' => today()->toDateString(), 'to' => today()->toDateString()];
        $this->get(route('reports.show', $params))->assertOk()->assertSee('partners.capital.record')->assertSee('partners.profit.allocate');
        $this->put(route('settings.update', 'partners'), ['partner_profit_sharing' => 0])->assertRedirect();
        $this->get(route('reports.show', $params))->assertOk()->assertSee('partners.capital.record')->assertDontSee('partners.profit.allocate');
        config(['features.partners' => false]);
        $this->get(route('reports.show', $params))->assertOk()->assertDontSee('partners.capital.record')->assertDontSee('partners.profit.allocate')->assertDontSee('settings.partners');
        $this->assertDatabaseCount('partner_capital_transactions', 1);
        $this->assertDatabaseCount('partner_profit_transactions', 1);
    }

    public function test_audit_access_does_not_bypass_partner_financial_permissions(): void
    {
        $partner = $this->partner();
        $this->capital($partner)->assertRedirect();
        $this->enableProfit();
        $this->allocation()->assertRedirect();
        $role = Role::create(['name' => 'Audit only']);
        $role->permissions()->attach(Permission::where('name', 'reports.audit')->value('id'));
        $this->actingAs(User::factory()->create(['role_id' => $role->id]));
        $this->get(route('reports.show', ['report' => 'audit', 'from' => today()->toDateString(), 'to' => today()->toDateString()]))
            ->assertOk()->assertDontSee('partners.capital.record')->assertDontSee('partners.profit.allocate');
    }

    public function test_services_recheck_flags_without_relying_only_on_routes(): void
    {
        $partner = $this->partner();
        config(['features.partners' => false]);
        $this->expectException(HttpException::class);
        app(PartnerLedgerService::class)->recordCapital($partner, $this->entry(['type' => 'INVESTMENT']));
    }
}
