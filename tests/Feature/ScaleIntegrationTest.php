<?php

namespace Tests\Feature;

use App\Models\PaymentMethod;
use App\Models\Permission;
use App\Models\Product;
use App\Models\Role;
use App\Models\ScaleProduct;
use App\Models\Unit;
use App\Models\User;
use App\Services\RegisterService;
use App\Services\SettingsService;
use App\Support\Permissions;
use App\Support\Scale;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class ScaleIntegrationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        config(['features.scale' => true, 'features.expiry' => false]);
        $this->admin = User::whereHas('role', fn ($q) => $q->where('name', 'Administrator'))->firstOrFail();
        $this->actingAs($this->admin);
        app(RegisterService::class)->open($this->admin->id, '0');
        $unit = Unit::firstOrCreate(['short_name' => 'kg'], ['name' => 'Kilogram', 'allow_decimal' => true, 'active' => true]);
        $this->product = Product::create(['name' => 'Scale apples', 'sku' => 'SCALE-APPLE', 'unit_id' => $unit->id, 'cost' => '100', 'price' => '200', 'stock' => '20', 'active' => true]);
        $this->layer($this->product, '20', '200');
        ScaleProduct::create(['product_id' => $this->product->id, 'mass_unit' => 'kg']);
    }

    private function layer(Product $p, string $stock, string $price): void
    {
        $p->stockLayers()->create(['primary_unit_id' => $p->unit_id, 'source_type' => 'OPENING', 'cost_price' => $p->cost, 'selling_price' => $price, 'original_quantity' => $stock, 'remaining_quantity' => $stock, 'status' => 'ACTIVE', 'received_at' => now()]);
    }

    private function data(array $extra = []): array
    {
        return array_replace(['items' => [], 'product_id' => $this->product->id, 'source' => 'SERIAL', 'weight' => '0.750', 'weight_unit' => 'kg', 'stock_price' => '200', 'use_default_discount' => true, 'discount_type' => 'AMOUNT', 'discount_value' => '0'], $extra);
    }

    public function test_disabled_hides_surfaces_blocks_routes_and_preserves_role_assignments(): void
    {
        config(['features.scale' => false]);
        foreach (['scale.settings', 'scale.products', 'scale.guide'] as $route) {
            $this->get(route($route))->assertNotFound();
        }
        $this->postJson(route('scale.quote'), $this->data())->assertNotFound();
        $this->putJson(route('scale.settings.update'), [])->assertNotFound();
        $this->postJson(route('scale.products.store'), [])->assertNotFound();
        $this->deleteJson(route('scale.products.destroy', ScaleProduct::first()))->assertNotFound();
        $this->get(route('pos.index'))->assertOk()->assertDontSee('id="open-scale"', false)->assertDontSee('id="scale-config"', false);
        $this->get(route('settings.index'))->assertOk()->assertDontSee('Weighing scale');
        $this->get(route('manage.create', 'roles'))->assertOk()->assertDontSee('Weighing scale');
        $this->assertFalse($this->admin->hasPermission('scale.use'));
        $this->assertArrayNotHasKey('scale.use', Permissions::visible());
        $role = Role::create(['name' => 'Scale cashier']);
        $permission = Permission::where('name', 'scale.use')->firstOrFail();
        $role->permissions()->attach($permission);
        $this->put(route('manage.update', ['roles', $role]), ['name' => 'Scale cashier', 'sales_visibility' => 'OWN', 'permissions' => []])->assertSessionHasNoErrors();
        $this->assertTrue($role->fresh()->permissions->contains('id', $permission->id));
        $this->put(route('manage.update', ['roles', $role]), ['name' => 'Scale cashier', 'permissions' => [$permission->id]])->assertSessionHasErrors('permissions');
        $this->assertDatabaseCount('scale_products', 1);
    }

    public function test_enabled_popup_settings_and_products_are_live_only(): void
    {
        $this->get(route('pos.index'))->assertOk()->assertSee('id="open-scale"', false)->assertSee('F8')->assertSee('id="scale-dialog"', false)->assertDontSee('Scan scale label');
        $this->get(route('scale.settings'))->assertOk()->assertSee('Scale products')->assertDontSee('PLU')->assertDontSee('name="scale_prefix"', false);
        $this->getJson(route('scale.products'))->assertOk()->assertJsonPath('0.scale.mass_unit', 'kg');
        $this->postJson(route('scale.quote'), $this->data(['source' => 'LABEL']))->assertUnprocessable();
        $this->postJson(route('scale.quote'), $this->data(['source' => 'MANUAL']))->assertUnprocessable();
    }

    public function test_live_kg_and_grams_give_same_quantity_price_and_default_discount(): void
    {
        $this->product->update(['default_discount_type' => 'PERCENT', 'default_discount_value' => '10']);
        foreach ([['0.750', 'kg'], ['750', 'g']] as [$weight,$unit]) {
            $this->postJson(route('scale.quote'), $this->data(['weight' => $weight, 'weight_unit' => $unit]))->assertOk()->assertJsonPath('quantity', '0.750')->assertJsonPath('line.line_subtotal', '150.00')->assertJsonPath('line.total', '135.00');
        }
        $this->assertEquals('20.000', $this->product->fresh()->stock);
    }

    public function test_invalid_units_capacity_precision_and_reserved_stock_are_rejected(): void
    {
        foreach ([['weight' => '0'], ['weight' => '-1'], ['weight' => '31'], ['weight_unit' => 'lb']] as $extra) {
            $this->postJson(route('scale.quote'), $this->data($extra))->assertUnprocessable();
        }
        app(SettingsService::class)->put('system', ['quantity_decimals' => 2]);
        $this->postJson(route('scale.quote'), $this->data(['weight' => '0.755']))->assertUnprocessable();
        app(SettingsService::class)->put('system', ['quantity_decimals' => 3]);
        $this->postJson(route('scale.quote'), $this->data(['items' => [['product_id' => $this->product->id, 'quantity' => '19.500', 'stock_price' => '200']]]))->assertUnprocessable();
    }

    public function test_manual_discount_setting_and_amount_checks_are_enforced(): void
    {
        $data = $this->data(['use_default_discount' => false, 'discount_type' => 'PERCENT', 'discount_value' => '5']);
        $this->postJson(route('scale.quote'), $data)->assertOk()->assertJsonPath('line.total', '142.50');
        $this->postJson(route('scale.quote'), array_replace($data, ['discount_value' => '101']))->assertUnprocessable();
        app(SettingsService::class)->put('scale', ['scale_discounts' => false]);
        $this->postJson(route('scale.quote'), $data)->assertForbidden();
    }

    public function test_cashier_needs_explicit_access_and_mass_units_are_required(): void
    {
        $role = Role::create(['name' => 'Limited cashier']);
        $role->permissions()->attach(Permission::where('name', 'pos.access')->firstOrFail());
        $user = User::create(['name' => 'Cashier', 'email' => 'scale@example.test', 'password' => 'password', 'role_id' => $role->id]);
        $this->actingAs($user);
        $this->get(route('pos.index'))->assertOk()->assertDontSee('id="open-scale"', false);
        $this->getJson(route('scale.products'))->assertForbidden();
        $this->postJson(route('scale.quote'), $this->data())->assertForbidden();
        $this->get(route('scale.settings'))->assertForbidden();
        $this->flushSession();
        $this->actingAs($this->admin);
        $piece = Product::create(['name' => 'Piece product', 'sku' => 'PIECE', 'unit_id' => Unit::where('short_name', 'pcs')->value('id'), 'price' => 100, 'cost' => 10, 'stock' => 1, 'active' => true]);
        $this->postJson(route('scale.products.store'), ['product_id' => $piece->id])->assertUnprocessable();
    }

    public function test_weighed_line_completes_normal_checkout_and_deducts_exact_stock(): void
    {
        $weighed = $this->postJson(route('scale.quote'), $this->data())->assertOk()->json('item');
        $data = ['items' => [$weighed], 'payment_method_id' => PaymentMethod::where('type', 'CASH')->value('id')];
        $quote = $this->postJson(route('pos.quote'), $data)->assertOk()->json();
        $result = $this->postJson(route('pos.complete'), $data + ['amount_paid' => '150.00', 'checkout_token' => (string) Str::uuid(), 'quote_hash' => $quote['quote_hash']])->assertOk();
        $this->assertEquals('19.250', $this->product->fresh()->stock);
        $this->assertDatabaseHas('sale_items', ['product_id' => $this->product->id, 'quantity' => '0.750', 'total' => '150.00']);
        $this->get($result->json('receipt_url'))->assertOk()->assertSee('0.75');
    }

    public function test_gram_primary_unit_settings_validation_and_disabled_relation(): void
    {
        $unit = Unit::firstOrCreate(['short_name' => 'g'], ['name' => 'Gram', 'allow_decimal' => false, 'active' => true]);
        $p = Product::create(['name' => 'Tea by gram', 'sku' => 'TEA-G', 'unit_id' => $unit->id, 'cost' => '0.10', 'price' => '0.20', 'stock' => '5000', 'active' => true]);
        $this->layer($p, '5000', '0.20');
        $this->post(route('scale.products.store'), ['product_id' => $p->id])->assertSessionHasNoErrors();
        $this->postJson(route('scale.quote'), $this->data(['product_id' => $p->id, 'weight' => '750', 'weight_unit' => 'g', 'stock_price' => '0.20']))->assertOk()->assertJsonPath('quantity', '750.000')->assertJsonPath('line.total', '150.00');
        $settings = Scale::settings();
        $this->put(route('scale.settings.update'), $settings)->assertSessionHasNoErrors();
        $this->putJson(route('scale.settings.update'),array_replace($settings,['scale_max_kg' => 31]))->assertUnprocessable();
        $this->product->load('scaleMapping');
        config(['features.scale' => false]);
        $this->assertArrayNotHasKey('scale_mapping',$this->product->toArray());
    }
}
