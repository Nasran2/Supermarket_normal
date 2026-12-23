<?php

namespace Tests\Feature;

use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\Role;
use App\Models\Sale;
use App\Models\TaxInvoice;
use App\Models\Unit;
use App\Models\User;
use App\Services\QrBillingService;
use App\Services\RegisterService;
use App\Services\SaleRevisionService;
use App\Services\SaleService;
use App\Services\SettingsService;
use App\Services\TaxInvoiceService;
use App\Support\BillLanguage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ArabicProductNamesTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->admin = User::where('username', 'admin')->firstOrFail();
        $this->actingAs($this->admin);
        config(['features.bill_languages' => true, 'product_translation.provider' => 'mymemory']);
        Http::preventStrayRequests();
    }

    private function productData(array $values = []): array
    {
        return $values + ['name' => 'English Fresh Milk', 'name_ar' => 'حليب طازج', 'arabic_enabled' => true, 'sku' => 'AR-'.Str::random(7), 'unit_id' => Unit::where('short_name', 'pcs')->value('id'), 'cost' => '40', 'price' => '118', 'stock' => '30', 'low_stock' => '0', 'active' => true];
    }

    private function product(array $values = []): Product
    {
        return Product::create($this->productData($values));
    }

    private function sale(Product $product): Sale
    {
        app(RegisterService::class)->current($this->admin->id) ?: app(RegisterService::class)->open($this->admin->id, '0');
        $data = ['items' => [['product_id' => $product->id, 'quantity' => '1']], 'payment_method_id' => PaymentMethod::where('type', 'CASH')->value('id')];
        $quote = app(SaleService::class)->quote($data, $this->admin);

        return app(SaleService::class)->complete($data + ['amount_paid' => $quote['customer_payable'], 'quote_hash' => $quote['quote_hash'], 'checkout_token' => (string) Str::uuid()], $this->admin);
    }

    public function test_arabic_controls_default_on_with_english_typing_and_save_manual_corrections(): void
    {
        config(['features.bamini' => true]);
        app(SettingsService::class)->put('stock', ['product_name_typing_mode' => 'bamini']);
        $this->get(route('manage.create', 'products'))->assertOk()->assertSee('data-product-arabic', false)->assertSee('data-default-mode="english"', false)->assertSee('English + Arabic');
        $data = $this->productData();
        $this->post(route('manage.store', 'products'), $data)->assertSessionHasNoErrors()->assertRedirect();
        $product = Product::where('sku', $data['sku'])->sole();
        $this->assertTrue($product->arabic_enabled);
        $this->assertSame('حليب طازج', $product->name_ar);
        $this->put(route('manage.update', ['products', $product->id]), array_replace($data, ['name_ar' => 'حليب كامل الدسم']))->assertSessionHasNoErrors();
        $this->assertSame('حليب كامل الدسم', $product->fresh()->name_ar);
        $this->assertSame('English Fresh Milk', $product->fresh()->name);
        Http::assertNothingSent();
    }

    public function test_feature_off_hides_controls_blocks_suggestions_and_preserves_saved_names(): void
    {
        $product = $this->product();
        config(['features.bill_languages' => false]);
        $this->get(route('manage.edit', ['products', $product->id]))->assertOk()->assertDontSee('data-product-arabic', false)->assertDontSee('name="name_ar"', false);
        $this->put(route('manage.update', ['products', $product->id]), $this->productData(['sku' => $product->sku, 'name_ar' => 'Unwanted overwrite', 'arabic_enabled' => false]))->assertSessionHasNoErrors();
        $this->assertSame('حليب طازج', $product->fresh()->name_ar);
        $this->assertTrue($product->fresh()->arabic_enabled);
        $this->postJson(route('products.arabic-name.suggest'), ['name' => 'Milk'])->assertNotFound();
        Http::assertNothingSent();
    }

    public function test_switch_off_retains_the_name_but_future_arabic_bills_use_english(): void
    {
        $product = $this->product();
        $this->put(route('manage.update', ['products', $product->id]), $this->productData(['sku' => $product->sku, 'arabic_enabled' => false]))->assertSessionHasNoErrors();
        $product->refresh();
        $this->assertFalse($product->arabic_enabled);
        $this->assertSame('حليب طازج', $product->name_ar);
        $sale = $this->sale($product);
        $this->assertNull($sale->items->sole()->name_ar);
        $this->get(route('sales.receipt', ['sale' => $sale, 'language' => 'ar']))->assertOk()->assertSee('English Fresh Milk')->assertDontSee('حليب طازج');
    }

    public function test_missing_arabic_name_falls_back_without_translating_at_checkout(): void
    {
        $sale = $this->sale($this->product(['name_ar' => null]));
        $this->get(route('sales.receipt', ['sale' => $sale, 'language' => 'ar']))->assertOk()->assertSee('English Fresh Milk');
        $this->assertSame('Legacy milk', BillLanguage::itemName(['description' => 'Legacy milk'], 'ar'));
        Http::assertNothingSent();
    }

    public function test_sale_names_are_historical_on_receipts_qr_bills_and_invoice_revisions(): void
    {
        $product = $this->product();
        $sale = $this->sale($product);
        $this->assertSame('حليب طازج', $sale->items->sole()->name_ar);
        $product->update(['name' => 'Changed English Name', 'name_ar' => 'الاسم الجديد', 'arabic_enabled' => false]);
        $this->get(route('sales.receipt', ['sale' => $sale, 'language' => 'en']))->assertOk()->assertSee('English Fresh Milk')->assertDontSee('حليب طازج');
        $this->get(route('sales.receipt', ['sale' => $sale, 'language' => 'ar']))->assertOk()->assertSee('حليب طازج')->assertDontSee('English Fresh Milk')->assertDontSee('الاسم الجديد');
        config(['features.qr_billing' => true]);
        app(QrBillingService::class)->forSale($sale);
        $url = route('bills.public', ['token' => $sale->fresh()->receipt_token]);
        $this->get($url.'?language=en')->assertOk()->assertSee('English Fresh Milk')->assertDontSee('حليب طازج');
        $this->get($url.'?language=ar')->assertOk()->assertSee('حليب طازج')->assertDontSee('English Fresh Milk');
        $sale = $sale->fresh();
        $revision = app(SaleRevisionService::class);
        $data = ['version' => $revision->version($sale), 'items' => [['product_id' => $product->id, 'quantity' => '2']], 'payment_method_id' => PaymentMethod::where('type', 'CASH')->value('id')];
        $quote = $revision->quote($sale, $data, $this->admin);
        $this->assertSame('حليب طازج', $quote['items'][0]['name_ar']);
        $revised = $revision->revise($sale, $data + ['amount_paid' => $quote['customer_payable'], 'quote_hash' => $quote['quote_hash'], 'checkout_token' => (string) Str::uuid()], $this->admin);
        $this->assertSame('حليب طازج', $revised->items->sole()->name_ar);
        $this->assertSame('English Fresh Milk', $revised->items->sole()->name);
    }

    public function test_tax_snapshot_and_pdf_previews_use_only_the_selected_product_name(): void
    {
        config(['features.customer_tax' => true]);
        app(SettingsService::class)->put('business', ['business_name' => 'Shop', 'tax_number' => '1234567', 'address' => 'Shop Street', 'phone' => '0110000000']);
        $product = $this->product();
        $sale = $this->sale($product);
        $snapshot = app(TaxInvoiceService::class)->snapshot($sale, ['name' => 'Buyer', 'tax_number' => '7654321', 'address' => 'Buyer Street', 'phone' => '0770000000'], ['delivery_date' => today()->toDateString(), 'place_of_supply' => 'Shop Street']);
        $invoice = TaxInvoice::create(['sale_id' => $sale->id, 'snapshot' => $snapshot]);
        $this->assertSame('حليب طازج', $snapshot['lines'][0]['description_ar']);
        $product->update(['name_ar' => 'الاسم الجديد']);
        $this->get(route('sales.tax.preview', ['sale' => $sale, 'language' => 'en']))->assertOk()->assertSee('English Fresh Milk')->assertDontSee('حليب طازج');
        $this->get(route('sales.tax.preview', ['sale' => $sale, 'language' => 'ar']))->assertOk()->assertSee('حليب طازج')->assertDontSee('English Fresh Milk')->assertDontSee('الاسم الجديد');
        foreach (['en', 'ar'] as $language) {
            $this->get(route('sales.tax.download', ['sale' => $sale, 'language' => $language]))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        }
        $this->assertSame($snapshot, $invoice->fresh()->snapshot);
    }

    public function test_product_search_can_find_enabled_arabic_names(): void
    {
        $product = $this->product();
        $this->assertSame([$product->id], Product::searchName('حليب')->pluck('id')->all());
        $product->update(['arabic_enabled' => false]);
        $this->assertCount(0, Product::searchName('حليب')->get());
        $product->update(['arabic_enabled' => true]);
        config(['features.bill_languages' => false]);
        $this->assertCount(0, Product::searchName('حليب')->get());
    }

    public function test_suggestions_are_cached_and_never_change_the_product_or_translate_on_save(): void
    {
        Http::fake(['api.mymemory.translated.net/*' => Http::response(['responseStatus' => 200, 'responseData' => ['translatedText' => 'حليب &amp; شاي']], 200)]);
        for ($i = 0; $i < 2; $i++) {
            $this->postJson(route('products.arabic-name.suggest'), ['name' => 'Milk and tea'])->assertOk()->assertJsonPath('name_ar', 'حليب & شاي');
        }
        Http::assertSentCount(1);
        Http::assertSent(fn ($request) => $request['q'] === 'Milk and tea' && $request['langpair'] === 'en|ar');
        $this->assertSame(0, Product::count());
    }

    public function test_suggestions_require_existing_product_permissions(): void
    {
        $role = Role::create(['name' => 'No product edits', 'sales_visibility' => 'OWN']);
        $user = User::create(['name' => 'Cashier', 'username' => 'ar-cashier', 'email' => 'ar@example.test', 'password' => 'password', 'role_id' => $role->id, 'active' => true]);
        $this->actingAs($user)->postJson(route('products.arabic-name.suggest'), ['name' => 'Milk'])->assertForbidden();
        Http::assertNothingSent();
    }

    public static function invalidNames(): array
    {
        return [[[]], [''], ['حليب'], ['வணக்கம்'], [str_repeat('x', 256)]];
    }

    #[DataProvider('invalidNames')]
    public function test_invalid_suggestion_input_is_rejected_without_provider_calls(mixed $name): void
    {
        $this->postJson(route('products.arabic-name.suggest'), ['name' => $name])->assertUnprocessable();
        Http::assertNothingSent();
    }

    public function test_product_arabic_fields_are_validated(): void
    {
        $this->postJson(route('manage.store', 'products'), $this->productData(['name_ar' => str_repeat('ع', 256)]))->assertUnprocessable()->assertJsonValidationErrors('name_ar');
        $this->postJson(route('manage.store', 'products'), $this->productData(['arabic_enabled' => 'yes']))->assertUnprocessable()->assertJsonValidationErrors('arabic_enabled');
    }

    public static function failures(): array
    {
        return [[500, ['error' => 'Unavailable']], [200, ['responseStatus' => 403, 'quotaFinished' => true]], [200, ['responseStatus' => 200, 'responseData' => ['translatedText' => 'MYMEMORY WARNING: LIMIT REACHED']]], [200, ['responseStatus' => 200, 'responseData' => ['translatedText' => 'Milk']]]];
    }

    #[DataProvider('failures')]
    public function test_provider_failures_allow_manual_entry_and_are_not_saved_as_arabic(int $status, array $body): void
    {
        Http::fake(['api.mymemory.translated.net/*' => Http::response($body, $status)]);
        $this->postJson(route('products.arabic-name.suggest'), ['name' => 'Milk'])->assertStatus(503)->assertJsonPath('message', 'No Arabic suggestion is available right now. Enter or correct the Arabic name manually.');
        $data = $this->productData();
        $this->post(route('manage.store', 'products'), $data)->assertSessionHasNoErrors();
        $this->assertSame('حليب طازج', Product::where('sku', $data['sku'])->sole()->name_ar);
    }

    public function test_manual_only_configuration_never_calls_a_translation_service(): void
    {
        config(['product_translation.provider' => 'none']);
        $this->get(route('manage.create', 'products'))->assertOk()->assertSee('data-auto-translation="0"', false)->assertSee('Enter the Arabic name manually. English bills will keep the main name.');
        $this->postJson(route('products.arabic-name.suggest'), ['name' => 'Milk'])->assertStatus(503);
        Http::assertNothingSent();
    }
}
