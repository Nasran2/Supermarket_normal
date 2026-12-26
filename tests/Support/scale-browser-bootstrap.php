<?php

use App\Models\Product;
use App\Models\Role;
use App\Models\ScaleProduct;
use App\Models\Unit;
use App\Models\User;
use App\Services\RegisterService;
use App\Services\SettingsService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (config('database.default') !== 'sqlite' || ! str_contains(config('database.connections.sqlite.database'), 'scale-browser.sqlite')) {
    throw new RuntimeException('Use the isolated scale-browser.sqlite fixture.');
}
Artisan::call('migrate', ['--seed' => true, '--force' => true]);
$admin = User::firstOrCreate(['username' => 'scale-demo'], ['name' => 'Scale Demo', 'email' => 'scale-demo@example.test', 'password' => 'Scale-demo-test-2026', 'role_id' => Role::where('name', 'Administrator')->value('id'), 'active' => true]);
auth()->login($admin);
if (! app(RegisterService::class)->current($admin->id)) {
    app(RegisterService::class)->open($admin->id, '0');
}
$unit = Unit::where('short_name', 'kg')->firstOrFail();
$p = Product::firstOrCreate(['sku' => 'SCALE-APPLES'], ['name' => 'Fresh apples', 'unit_id' => $unit->id, 'cost' => '100', 'price' => '200', 'stock' => '20', 'active' => true, 'default_discount_type' => 'PERCENT', 'default_discount_value' => '10']);
if (! $p->stockLayers()->exists()) {
    $p->stockLayers()->create(['primary_unit_id' => $unit->id, 'source_type' => 'OPENING', 'cost_price' => '100', 'selling_price' => '200', 'original_quantity' => '20', 'remaining_quantity' => '20', 'status' => 'ACTIVE', 'received_at' => now()]);
}
ScaleProduct::updateOrCreate(['product_id' => $p->id], ['mass_unit' => 'kg']);

app(SettingsService::class)->put('business', ['business_name' => 'Scale demonstration shop']);
echo "Isolated scale browser fixture ready.\n";
