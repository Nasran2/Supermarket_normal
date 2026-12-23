<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\PaymentMethod;
use App\Models\Permission;
use App\Models\Product;
use App\Models\Role;
use App\Models\Sale;
use App\Models\TaxInvoice;
use App\Models\Unit;
use App\Models\User;
use App\Services\RegisterService;
use App\Services\SaleService;
use App\Services\SettingsService;
use App\Support\Agents;
use App\Support\BillLanguage;
use App\Support\Permissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class AgentBillingFeaturesTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->admin = User::where('username', 'admin')->firstOrFail();
        $this->actingAs($this->admin);
        app(RegisterService::class)->open($this->admin->id, '0');
    }

    private function sale(): Sale
    {
        $product = Product::create(['name' => 'Test milk حليب', 'sku' => 'LANG-'.Str::random(5), 'unit_id' => Unit::where('short_name', 'pcs')->value('id'), 'price' => '118', 'cost' => '40', 'stock' => '20', 'active' => true]);
        $data = ['items' => [['product_id' => $product->id, 'quantity' => '2']], 'payment_method_id' => PaymentMethod::where('type', 'CASH')->value('id')];
        $service = app(SaleService::class);
        $quote = $service->quote($data, $this->admin);

        return $service->complete($data + ['amount_paid' => $quote['customer_payable'], 'checkout_token' => (string) Str::uuid(), 'quote_hash' => $quote['quote_hash']], $this->admin);
    }

    public static function combinations(): array
    {
        return [[false, false], [true, false], [false, true], [true, true]];
    }

    #[DataProvider('combinations')]
    public function test_independent_flag_matrix_preserves_sales_and_printing(bool $agents, bool $billing): void
    {
        config(['features.agents' => $agents, 'features.bill_languages' => $billing]);
        $sale = $this->sale();
        $this->assertSame($agents, Agents::enabled());
        $this->assertSame($billing, BillLanguage::enabled());
        $response = $this->get(route('pos.index'))->assertOk();
        $agents ? $response->assertSee('href="'.route('agents.index').'"', false) : $response->assertDontSee('href="'.route('agents.index').'"', false);
        $billing ? $response->assertSee('data-bill-language-dialog', false) : $response->assertDontSee('data-bill-language-dialog', false);
        $this->get(route('agents.index'))->assertStatus($agents ? 200 : 404);
        $this->get(route('agents.payments.index'))->assertStatus($agents ? 200 : 404);
        $receipt = $this->get(route('sales.receipt', $sale))->assertOk()->assertSee('236.00');
        $billing ? $receipt->assertSee('data-bill-print-current', false) : $receipt->assertSee('onclick="window.print()"', false);
        $arabic = $this->get(route('sales.receipt', ['sale' => $sale, 'language' => 'ar']));
        $billing ? $arabic->assertOk()->assertSee('lang="ar" dir="rtl"', false)->assertSee('الإجمالي النهائي')->assertSee('236.00') : $arabic->assertNotFound();
        $this->assertDatabaseCount('sales', 1);
    }

    #[DataProvider('combinations')]
    public function test_environment_flags_are_independent(bool $agents, bool $billing): void
    {
        $process = new Process([PHP_BINARY, '-r', 'require "vendor/autoload.php"; $c=require "config/features.php"; echo json_encode([$c["agents"],$c["bill_languages"]]);'], base_path(), ['AGENT_MANAGEMENT_ENABLED' => $agents ? 'true' : 'false', 'ARABIC_ENGLISH_BILLING_ENABLED' => $billing ? 'true' : 'false']);
        $process->mustRun();
        $this->assertSame([$agents, $billing], json_decode($process->getOutput(), true));
    }

    public static function strictValues(): array
    {
        return [['true', true], ['false', false], [null, false], ['1', false], ['yes', false], ['invalid', false], ['TRUE', false], ['', false]];
    }

    #[DataProvider('strictValues')]
    public function test_both_environment_flags_accept_only_literal_true(?string $value, bool $expected): void
    {
        $process = new Process([PHP_BINARY, '-r', 'require "vendor/autoload.php"; $c=require "config/features.php"; echo json_encode([$c["agents"],$c["bill_languages"]]);'], base_path(), ['AGENT_MANAGEMENT_ENABLED' => $value ?? false, 'ARABIC_ENGLISH_BILLING_ENABLED' => $value ?? false]);
        $process->mustRun();
        $this->assertSame([$expected, $expected], json_decode($process->getOutput(), true));
    }

    public function test_agent_records_validate_settings_and_deactivation_preserves_rows(): void
    {
        config(['features.agents' => true]);
        $data = ['name' => 'Referral agent', 'phone' => '123456789', 'email' => 'agent@example.test', 'commission_type' => 'PERCENT', 'commission_value' => '10.25'];
        $this->postJson(route('agents.store'), $data)->assertRedirect();
        $agent = Agent::sole();
        $this->get(route('agents.show', $agent))->assertOk()->assertSee('Referral agent')->assertSee('10.25%');
        foreach ([['commission_value' => '100.01'], ['commission_value' => '1.001'], ['commission_value' => '-1'], ['commission_type' => 'invalid']] as $invalid) {
            $this->putJson(route('agents.update', $agent), array_replace($data, $invalid))->assertUnprocessable();
        }
        $this->putJson(route('agents.update', $agent), array_replace($data, ['commission_type' => 'FIXED', 'commission_value' => '125.50']))->assertRedirect();
        $this->post(route('agents.deactivate', $agent))->assertRedirect();
        $this->assertFalse($agent->fresh()->active);
        config(['features.agents' => false]);
        $this->get(route('agents.show', $agent))->assertNotFound();
        $this->get(route('agents.edit', $agent))->assertNotFound();
        $this->postJson(route('agents.store'), $data)->assertNotFound();
        $this->putJson(route('agents.update', $agent), $data)->assertNotFound();
        $this->postJson(route('agents.deactivate', $agent))->assertNotFound();
        $this->assertDatabaseCount('agents', 1);
        $this->assertSame('125.50', $agent->fresh()->commission_value);
        $this->assertArrayNotHasKey('agents.view', Permissions::visible());
        $this->assertFalse($this->admin->hasPermission('agents.view'));
    }

    public function test_agent_routes_enforce_roles_and_return_404_when_disabled_even_for_guests(): void
    {
        config(['features.agents' => true]);
        $role = Role::create(['name' => 'Agent viewer']);
        $role->permissions()->attach(Permission::where('name', 'agents.view')->value('id'));
        $this->flushSession();
        $this->actingAs(User::factory()->create(['role_id' => $role->id]));
        $this->get(route('agents.index'))->assertOk();
        $this->get(route('agents.create'))->assertForbidden();
        $this->postJson(route('agents.store'), [])->assertForbidden();
        $this->app['auth']->forgetGuards();
        config(['features.agents' => false]);
        $this->getJson(route('agents.index'))->assertNotFound();
    }

    public function test_sale_agent_selection_is_authorized_active_and_preserved_when_disabled(): void
    {
        config(['features.agents' => true]);
        $agent = Agent::create(['name' => 'Sale agent', 'commission_type' => 'PERCENT', 'commission_value' => '10']);
        $product = Product::create(['name' => 'Agent groceries', 'sku' => 'AGENT-QA', 'unit_id' => Unit::where('short_name', 'pcs')->value('id'), 'price' => '100', 'cost' => '40', 'stock' => '50', 'active' => true]);
        $data = ['agent_id' => $agent->id, 'items' => [['product_id' => $product->id, 'quantity' => '2']], 'payment_method_id' => PaymentMethod::where('type', 'CASH')->value('id')];
        $this->get(route('pos.index'))->assertOk()->assertSee('id="sale-agent"', false)->assertSee('Sale agent');
        $quote = $this->postJson(route('pos.quote'), $data)->assertOk()->assertJsonMissingPath('agent_snapshot')->json();
        $complete = $data + ['amount_paid' => '200', 'quote_hash' => $quote['quote_hash'], 'checkout_token' => (string) Str::uuid()];
        $this->postJson(route('pos.complete'), $complete)->assertOk();
        $this->postJson(route('pos.complete'), $complete)->assertOk();
        $sale = Sale::sole();
        $this->assertSame($agent->id, $sale->agent_id);
        $this->assertDatabaseCount('sales', 1);
        $agent->update(['active' => false]);
        $this->postJson(route('pos.quote'), $data)->assertUnprocessable();
        config(['features.agents' => false]);
        $this->postJson(route('pos.quote'), $data)->assertUnprocessable();
        $this->get(route('pos.index'))->assertOk()->assertDontSee('id="sale-agent"', false);
        $this->get(route('sales.show', $sale))->assertOk()->assertDontSee('Referral agent:');
        $this->assertSame($agent->id, $sale->fresh()->agent_id);
        config(['features.agents' => true]);
        $this->get(route('sales.show', $sale))->assertOk()->assertSee('Referral agent: Sale agent');
    }

    public function test_receipts_are_single_language_with_identical_amounts_and_validate_language(): void
    {
        config(['features.bill_languages' => true]);
        $sale = $this->sale();
        $english = $this->get(route('sales.receipt', ['sale' => $sale, 'language' => 'en']))->assertOk()->assertSee('lang="en" dir="ltr"', false)->assertSee('GRAND TOTAL')->assertDontSee('الإجمالي النهائي');
        $arabic = $this->get(route('sales.receipt', ['sale' => $sale, 'language' => 'ar']))->assertOk()->assertSee('الإجمالي النهائي')->assertDontSee('GRAND TOTAL')->assertSee('DejaVuSans.ttf');
        foreach ([$english, $arabic] as $response) {
            $response->assertSee('Test milk حليب')->assertSee('236.00')->assertSee($sale->invoice);
        }
        $this->getJson(route('sales.receipt', ['sale' => $sale, 'language' => 'fr']))->assertUnprocessable();
        $this->getJson(route('sales.receipt', ['sale' => $sale, 'language' => ['ar']]))->assertUnprocessable();
        $this->get(route('sales.receipt', ['sale' => $sale, 'print' => 1]))->assertOk()->assertSee('data-bill-request-language', false)->assertDontSee('sizeReceiptPage();window.print();', false);
    }

    public function test_public_receipt_language_uses_the_same_flag_and_hides_private_links(): void
    {
        config(['sms.enabled' => true, 'features.bill_languages' => true]);
        $sale = $this->sale();
        $token = Str::random(64);
        $sale->forceFill(['receipt_token' => $token])->save();
        $this->get(route('receipts.public', ['token' => $token, 'language' => 'ar']))->assertOk()->assertSee('lang="ar" dir="rtl"', false)->assertSee('الإجمالي النهائي')->assertDontSee('href="'.route('sales.show', $sale).'"', false);
        config(['features.bill_languages' => false]);
        $this->get(route('receipts.public', ['token' => $token, 'language' => 'ar']))->assertNotFound();
        $this->get(route('receipts.public', $token))->assertOk()->assertSee('GRAND TOTAL')->assertDontSee('data-bill-language-dialog', false);
    }

    public function test_tax_preview_and_pdf_keep_selected_language_and_snapshot(): void
    {
        config(['features.customer_tax' => true, 'features.bill_languages' => true]);
        app(SettingsService::class)->put('business', ['business_name' => 'Test Store', 'tax_number' => '123456', 'address' => 'Store address', 'phone' => '12345678']);
        $sale = $this->sale();
        $this->postJson(route('sales.tax.store', $sale), ['name' => 'Arabic customer عميل', 'tax_number' => '456789', 'phone' => '1234567', 'address' => 'Customer address', 'delivery_date' => today()->toDateString(), 'place_of_supply' => 'Shop'])->assertOk();
        $snapshot = TaxInvoice::sole()->snapshot;
        $this->get(route('sales.tax.preview', ['sale' => $sale, 'language' => 'ar']))->assertOk()->assertSee('فاتورة ضريبية')->assertDontSee('>Tax Invoice<', false)->assertSee('language=ar', false)->assertSee('236.00');
        $pdf = $this->get(route('sales.tax.download', ['sale' => $sale, 'language' => 'ar']))->assertOk()->assertHeader('Content-Type', 'application/pdf')->getContent();
        $this->assertStringStartsWith('%PDF-', $pdf);
        $this->assertSame($snapshot, TaxInvoice::sole()->snapshot);
        $this->get(route('sales.tax.download', ['sale' => $sale, 'language' => 'en']))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        config(['features.bill_languages' => false]);
        $this->get(route('sales.tax.download', ['sale' => $sale, 'language' => 'ar']))->assertNotFound();
        $this->get(route('sales.tax.preview', ['sale' => $sale, 'language' => 'ar']))->assertNotFound();
        $this->get(route('sales.tax.download', $sale))->assertOk();
    }
}
