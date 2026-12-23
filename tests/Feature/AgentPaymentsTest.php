<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\AgentPayment;
use App\Models\AuditLog;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\AgentPaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class AgentPaymentsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Agent $agent;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        config(['features.agents' => true]);
        $this->travelTo(now()->setDate(2026, 12, 23)->startOfDay());
        $this->admin = User::where('username', 'admin')->firstOrFail();
        $this->actingAs($this->admin);
        $this->agent = Agent::create(['name' => 'Amina Hassan', 'commission_type' => 'PERCENT', 'commission_value' => '10']);
    }

    private function data(array $changes = []): array
    {
        return array_replace(['agent_id' => $this->agent->id, 'paid_on' => today()->toDateString(), 'amount' => '100.25', 'reference' => 'BANK-120', 'notes' => 'Already paid by bank transfer', 'request_token' => (string) Str::uuid()], $changes);
    }

    private function permissions(array $permissions): User
    {
        $role = Role::create(['name' => 'Payment role '.Str::random(6)]);
        $role->permissions()->attach(Permission::whereIn('name', $permissions)->pluck('id'));
        $user = User::factory()->create(['role_id' => $role->id]);
        $this->flushSession();
        $this->actingAs($user);

        return $user;
    }

    public function test_recorded_payment_preserves_exact_amount_actor_date_and_audit_without_changing_other_ledgers(): void
    {
        $this->post(route('agents.payments.store'), $this->data())->assertRedirect(route('agents.payments.index', ['agent_id' => $this->agent->id]));
        $payment = AgentPayment::sole();
        $this->assertSame('100.25', $payment->amount);
        $this->assertSame('2026-12-23', $payment->paid_on->toDateString());
        $this->assertSame($this->admin->id, $payment->user_id);
        $this->assertDatabaseHas('agent_payments', ['id' => $payment->id, 'paid_on' => '2026-12-23', 'reference' => 'BANK-120']);
        $audit = AuditLog::where('action', 'agents.commission.payment')->sole();
        $this->assertSame((string) $payment->id, (string) $audit->subject_id);
        $this->assertSame('100.25', $audit->after['amount']);
        foreach (['sales', 'expenses', 'register_movements', 'partner_capital_transactions', 'partner_profit_transactions'] as $table) {
            $this->assertSame(0, DB::table($table)->count(), $table.' must be unchanged');
        }
        $this->get(route('agents.payments.index'))->assertOk()->assertSee('100.25')->assertSee('BANK-120')->assertSee('Amina Hassan')->assertSee('data-agent-payment-form', false);
    }

    public function test_retry_is_idempotent_and_reused_token_cannot_change_a_payment(): void
    {
        $data = $this->data();
        $this->postJson(route('agents.payments.store'), $data)->assertRedirect();
        $this->postJson(route('agents.payments.store'), $data)->assertRedirect();
        $this->assertDatabaseCount('agent_payments', 1);
        $this->assertSame(1, AuditLog::where('action', 'agents.commission.payment')->count());
        $this->postJson(route('agents.payments.store'), array_replace($data, ['amount' => '100.26']))->assertUnprocessable()->assertJsonValidationErrors('request_token');
        $this->assertSame('100.25', AgentPayment::sole()->amount);
        $this->permissions(['agents.commission.view', 'agents.commission.pay']);
        $this->postJson(route('agents.payments.store'), $data)->assertUnprocessable()->assertJsonValidationErrors('request_token');
        $this->assertDatabaseCount('agent_payments', 1);
    }

    public function test_invalid_amounts_dates_agents_and_tokens_are_rejected(): void
    {
        foreach (['0', '-1', '1.001', '1e2', '1,000.00', '1000000000000', 'NaN'] as $amount) {
            $this->postJson(route('agents.payments.store'), $this->data(['amount' => $amount]))->assertUnprocessable()->assertJsonValidationErrors('amount');
        }
        foreach ([['paid_on' => '2026-12-24'], ['paid_on' => '2026-02-30'], ['agent_id' => 99999], ['request_token' => 'invalid'], ['reference' => str_repeat('x', 151)], ['notes' => str_repeat('x', 2001)]] as $changes) {
            $this->postJson(route('agents.payments.store'), $this->data($changes))->assertUnprocessable();
        }
        $this->assertDatabaseCount('agent_payments', 0);
        $this->assertSame(0, AuditLog::where('action', 'agents.commission.payment')->count());
    }

    public function test_inactive_agents_can_receive_final_payments_and_optional_fields_can_be_empty(): void
    {
        $this->agent->update(['active' => false]);
        $data = $this->data(['amount' => '0.01']);
        unset($data['reference'], $data['notes']);
        $this->postJson(route('agents.payments.store'), $data)->assertRedirect();
        $this->assertSame('0.01', AgentPayment::sole()->amount);
        $this->get(route('agents.payments.index'))->assertOk()->assertSee('Inactive agent')->assertSee('0.01');
        $this->assertFalse($this->agent->fresh()->active);
    }

    public function test_payment_permissions_are_independent_from_profile_access_and_writes_require_both_grants(): void
    {
        $this->permissions(['agents.view']);
        $this->get(route('agents.payments.index'))->assertForbidden();
        $this->postJson(route('agents.payments.store'), $this->data())->assertForbidden();
        $this->get(route('agents.index'))->assertOk()->assertDontSee('href="'.route('agents.payments.index').'"', false);
        $this->permissions(['agents.commission.view']);
        $this->get(route('agents.payments.index'))->assertOk()->assertDontSee('data-agent-payment-form', false);
        $this->get(route('agents.index'))->assertForbidden();
        $this->postJson(route('agents.payments.store'), $this->data())->assertForbidden();
        $this->permissions(['agents.commission.pay']);
        $this->get(route('agents.payments.index'))->assertForbidden();
        $this->postJson(route('agents.payments.store'), $this->data())->assertForbidden();
        $this->permissions(['agents.commission.view', 'agents.commission.pay']);
        $this->get(route('agents.payments.index'))->assertOk()->assertSee('data-agent-payment-form', false);
        $this->postJson(route('agents.payments.store'), $this->data())->assertRedirect();
    }

    public function test_disabling_agents_blocks_payment_endpoints_and_preserves_records(): void
    {
        $data = $this->data();
        $this->postJson(route('agents.payments.store'), $data)->assertRedirect();
        config(['features.agents' => false]);
        $this->get(route('agents.payments.index'))->assertNotFound();
        $this->postJson(route('agents.payments.store'), $this->data())->assertNotFound();
        $this->assertDatabaseCount('agent_payments', 1);
        $this->app['auth']->forgetGuards();
        $this->getJson(route('agents.payments.index'))->assertNotFound();
        $this->postJson(route('agents.payments.store'), $data)->assertNotFound();
    }

    public function test_service_itself_enforces_permissions(): void
    {
        $this->permissions(['agents.commission.view']);
        $this->expectException(HttpException::class);
        app(AgentPaymentService::class)->record($this->data());
    }

    public function test_history_filters_are_inclusive_and_totals_use_only_matching_payments(): void
    {
        $other = Agent::create(['name' => 'Other agent']);
        foreach ([['paid_on' => '2026-12-16', 'amount' => '700', 'reference' => 'Older payment'], ['paid_on' => '2026-12-17', 'amount' => '0.10', 'reference' => 'Boundary start'], ['paid_on' => '2026-12-23', 'amount' => '0.20', 'reference' => 'Boundary end'], ['paid_on' => '2026-12-23', 'amount' => '5', 'agent_id' => $other->id, 'reference' => 'Other payment']] as $data) {
            $this->post(route('agents.payments.store'), $this->data($data))->assertRedirect();
        }
        $this->get(route('agents.payments.index', ['range' => 'last7', 'agent_id' => $this->agent->id]))->assertOk()->assertViewHas('totalPaid', '0.30')->assertViewHas('paidAgents', 1)->assertSee('Boundary start')->assertSee('Boundary end')->assertDontSee('Older payment')->assertDontSee('Other payment');
        $this->get(route('agents.payments.index', ['from' => '2026-12-23', 'to' => '2026-12-23']))->assertOk()->assertViewHas('totalPaid', '5.20')->assertViewHas('paidAgents', 2)->assertDontSee('Boundary start');
        $this->get(route('agents.payments.index', ['q' => 'Boundary start']))->assertOk()->assertViewHas('totalPaid', '0.10')->assertDontSee('Boundary end');
        $this->get(route('agents.payments.index', ['range' => 'today']))->assertOk()->assertViewHas('totalPaid', '5.20');
        $this->get(route('agents.payments.index', ['range' => 'month']))->assertOk()->assertViewHas('totalPaid', '705.30');
        $this->getJson(route('agents.payments.index', ['range' => 'invalid']))->assertUnprocessable();
        $this->getJson(route('agents.payments.index', ['from' => '2026-12-23', 'to' => '2026-12-17']))->assertUnprocessable();
    }
}
