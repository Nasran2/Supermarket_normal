<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\Sale;
use App\Models\TaxInvoice;
use App\Models\Unit;
use App\Models\User;
use App\Services\QrBillingService;
use App\Services\RegisterService;
use App\Services\SaleService;
use App\Services\SettingsService;
use App\Services\SmsService;
use App\Services\TaxInvoiceService;
use App\Support\Audit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class QrBillingTest extends TestCase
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
        config(['sms.enabled' => false, 'app.url' => 'https://shop.example.test/supermarket']);
    }

    private function sale(array $extra = []): Sale
    {
        $product = Product::create(['name' => 'Bill milk حليب', 'sku' => 'QR-'.Str::random(5), 'unit_id' => Unit::where('short_name', 'pcs')->value('id'), 'price' => '118', 'cost' => '40', 'stock' => '20', 'active' => true]);
        $data = $extra + ['items' => [['product_id' => $product->id, 'quantity' => '2']], 'payment_method_id' => PaymentMethod::where('type', 'CASH')->value('id'), 'notes' => 'PRIVATE-INTERNAL-NOTE'];
        $service = app(SaleService::class);
        $quote = $service->quote($data, $this->admin);

        return $service->complete($data + ['amount_paid' => $quote['customer_payable'], 'checkout_token' => (string) Str::uuid(), 'quote_hash' => $quote['quote_hash']], $this->admin);
    }

    public static function flags(): array
    {
        return [[false, false], [false, true], [true, false], [true, true]];
    }

    #[DataProvider('flags')]
    public function test_qr_and_language_flags_are_independent_and_do_not_require_sms(bool $qr, bool $languages): void
    {
        config(['features.qr_billing' => $qr, 'features.bill_languages' => $languages]);
        $sale = $this->sale();
        $receipt = $this->get(route('sales.receipt', $sale))->assertOk();
        $qr ? $receipt->assertSee('data-bill-qr', false)->assertSee('data:image/png;base64,', false) : $receipt->assertDontSee('data-bill-qr', false);
        $token = $sale->fresh()->receipt_token;
        if (! $qr) {
            $this->assertNull($token);
        }
        $this->app['auth']->forgetGuards();
        $url = route('bills.public', ['token' => $token ?: str_repeat('a', 64)]);
        $public = $this->get($url);
        if (! $qr) {
            $public->assertNotFound();

            return;
        }
        $public->assertOk()->assertSee('English')->assertSee('Bill milk حليب')->assertSee('236.00')->assertHeader('Referrer-Policy', 'no-referrer')->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $languages ? $public->assertSee('العربية') : $public->assertDontSee('العربية');
        $arabic = $this->get($url.'?language=ar');
        $languages ? $arabic->assertOk()->assertSee('lang="ar" dir="rtl"', false)->assertSee('الإجمالي النهائي')->assertSee('236.00') : $arabic->assertNotFound();
    }

    public static function strictFlags(): array
    {
        return [['true', true], ['false', false], [null, false], ['', false], ['TRUE', false], ['1', false], ['yes', false], ['invalid', false]];
    }

    #[DataProvider('strictFlags')]
    public function test_qr_flag_only_accepts_literal_lowercase_true(?string $value, bool $expected): void
    {
        $process = new Process([PHP_BINARY, '-r', 'require "vendor/autoload.php"; $c=require "config/features.php"; echo json_encode($c["qr_billing"]);'], base_path(), ['QR_BILLING' => $value ?? false]);
        $process->mustRun();
        $this->assertSame($expected, json_decode($process->getOutput(), true));
    }

    public function test_qr_image_has_a_stable_private_link_uses_app_url_and_reuses_sms_token(): void
    {
        config(['features.qr_billing' => true]);
        $sale = $this->sale();
        $sale->forceFill(['receipt_token' => str_repeat('b', 64)])->save();
        $qr = app(QrBillingService::class);
        $first = $qr->forSale($sale);
        $second = $qr->forSale($sale);
        $this->assertSame('https://shop.example.test/supermarket/b/'.str_repeat('b', 64), $first['url']);
        $this->assertSame($first, $second);
        $png = base64_decode(substr($first['image'], strlen('data:image/png;base64,')), true);
        $this->assertStringStartsWith("\x89PNG\r\n\x1a\n", $png);
        $image = imagecreatefromstring($png);
        $this->assertSame(360, imagesx($image));
        $this->assertSame(360, imagesy($image));
        $this->assertSame('https://shop.example.test/supermarket/r/'.str_repeat('b', 64), app(SmsService::class)->receiptLink($sale));
        $this->assertSame(str_repeat('b', 64), $sale->fresh()->receipt_token);
        config(['features.qr_billing' => false]);
        $this->assertNull($qr->forSale($sale));
        $this->get(route('bills.public', ['token' => $sale->receipt_token]))->assertNotFound();
        $this->assertSame(str_repeat('b', 64), $sale->fresh()->receipt_token);
    }

    public function test_public_bill_has_complete_customer_values_but_no_private_staff_data(): void
    {
        config(['features.qr_billing' => true, 'features.bill_languages' => true, 'features.customer_tax' => true]);
        app(SettingsService::class)->put('customer_tax', ['vat_rate' => '18', 'vat_price_mode' => 'INCLUSIVE']);
        $customer = Customer::create(['name' => 'Receipt customer', 'address' => '10 Customer Street', 'phone' => '0770000000', 'active' => true]);
        $sale = $this->sale(['customer_id' => $customer->id, 'discount' => '20']);
        app(QrBillingService::class)->forSale($sale);
        $this->app['auth']->forgetGuards();
        $url = route('bills.public', ['token' => $sale->fresh()->receipt_token]);
        $page = $this->get($url)->assertOk()->assertSee('216.00')->assertSee('32.95')->assertSee('20.00')->assertSee('Receipt customer')->assertSee('10 Customer Street')->assertSee('118.00');
        $page->assertDontSee('PRIVATE-INTERNAL-NOTE')->assertDontSee('cost_total')->assertDontSee('commission')->assertDontSee('href="'.route('pos.index').'"', false)->assertDontSee('href="'.route('sales.show', $sale).'"', false);
        $this->getJson($url.'?language=fr')->assertUnprocessable();
        $this->getJson($url.'?language[]=ar')->assertUnprocessable();
        $this->get(route('bills.public', ['token' => str_repeat('z', 64)]))->assertNotFound();
        $this->get('/b/1')->assertNotFound();
    }

    public function test_qr_appears_in_both_tax_languages_and_pdfs_without_altering_the_snapshot(): void
    {
        config(['features.qr_billing' => true, 'features.bill_languages' => true, 'features.customer_tax' => true]);
        app(SettingsService::class)->put('business', ['business_name' => 'QR Shop', 'tax_number' => '1234567', 'address' => '10 Shop Street', 'phone' => '0110000000']);
        $sale = $this->sale();
        $snapshot = app(TaxInvoiceService::class)->snapshot($sale, ['name' => 'Tax buyer', 'tax_number' => '7654321', 'address' => 'Buyer Street', 'phone' => '0771234567'], ['delivery_date' => today()->toDateString(), 'place_of_supply' => 'Buyer Street']);
        $invoice = TaxInvoice::create(['sale_id' => $sale->id, 'snapshot' => $snapshot]);
        foreach (['en', 'ar'] as $language) {
            $this->get(route('sales.tax.preview', ['sale' => $sale, 'language' => $language]))->assertOk()->assertSee('data-bill-qr', false)->assertSee('data:image/png;base64,', false);
            $this->get(route('sales.tax.download', ['sale' => $sale, 'language' => $language]))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        }
        $this->assertSame($snapshot, $invoice->fresh()->snapshot);
        $token = $sale->fresh()->receipt_token;
        $this->app['auth']->forgetGuards();
        $this->get(route('bills.public', ['token' => $token]))->assertOk()->assertSee('Tax buyer')->assertSee('7654321')->assertSee('Buyer Street');
    }

    public function test_receipt_link_bearer_tokens_are_removed_from_audit_payloads(): void
    {
        $sale = $this->sale();
        Audit::record('qr.test', $sale, [], ['receipt_token' => 'PRIVATE-RECEIPT-TOKEN', 'invoice' => $sale->invoice]);
        $entry = AuditLog::where('action', 'qr.test')->sole();
        $this->assertArrayNotHasKey('receipt_token', $entry->after);
        $this->assertSame($sale->invoice, $entry->after['invoice']);
    }
}
