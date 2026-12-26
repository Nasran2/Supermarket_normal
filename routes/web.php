<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\BarcodeController;
use App\Http\Controllers\BarcodePresetController;
use App\Http\Controllers\ChequeController;
use App\Http\Controllers\CustomerPaymentController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DeveloperController;
use App\Http\Controllers\DocumentationController;
use App\Http\Controllers\ExpiryController;
use App\Http\Controllers\Hr\PayrollController;
use App\Http\Controllers\Hr\StaffController;
use App\Http\Controllers\Hr\WorkforceController;
use App\Http\Controllers\InstallerController;
use App\Http\Controllers\MigrationController;
use App\Http\Controllers\PosController;
use App\Http\Controllers\ProductTranslationController;
use App\Http\Controllers\PublicBillController;
use App\Http\Controllers\PurchaseController;
use App\Http\Controllers\PurchasePaymentController;
use App\Http\Controllers\RegisterController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\ResourceController;
use App\Http\Controllers\SaleController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\SmsController;
use App\Http\Controllers\SmsSettingsController;
use App\Http\Controllers\StockBatchController;
use App\Http\Controllers\StockController;
use App\Http\Controllers\StockPriceController;
use App\Http\Controllers\SuperAdminAuthController;
use App\Http\Controllers\SuperAdminController;
use App\Http\Controllers\SupplierAccountController;
use App\Http\Controllers\TaxInvoiceController;
use App\Http\Controllers\TransactionReturnController;
use App\Http\Middleware\BusinessContext;
use App\Http\Middleware\DemoMode;
use App\Http\Middleware\DeveloperAuthenticated;
use App\Http\Middleware\DeveloperControls;
use App\Http\Middleware\HrEnabled;
use App\Http\Middleware\SaleVisibility;
use App\Http\Middleware\SystemActive;
use Illuminate\Support\Facades\Route;

Route::prefix('developer')->name('developer.')->withoutMiddleware([
    BusinessContext::class,
    DemoMode::class,
    SystemActive::class,
    DeveloperControls::class,
])->group(function () {
    Route::get('/login', [DeveloperController::class, 'login'])->name('login');
    Route::post('/login', [DeveloperController::class, 'authenticate'])->middleware('throttle:10,1')->name('authenticate');
    Route::middleware(DeveloperAuthenticated::class)->group(function () {
        Route::get('/', [DeveloperController::class, 'index'])->name('controls');
        Route::put('/controls', [DeveloperController::class, 'update'])->name('update');
        Route::post('/logout', [DeveloperController::class, 'logout'])->name('logout');
    });
});

Route::prefix('twininstall')->name('installer.')->withoutMiddleware([
    BusinessContext::class,
    DemoMode::class,
    SystemActive::class,
])->group(function () {
    Route::get('/', [InstallerController::class, 'show'])->name('show');
    Route::post('/', [InstallerController::class, 'store'])->middleware('throttle:5,1')->name('store');
});
Route::redirect('/install', '/twininstall');
Route::redirect('/setup', '/twininstall');

Route::prefix('migration')->name('migration.')->withoutMiddleware([
    BusinessContext::class,
    DemoMode::class,
    SystemActive::class,
])->group(function () {
    Route::get('/', [MigrationController::class, 'index'])->name('index');
    Route::post('/run', [MigrationController::class, 'run'])->middleware('throttle:10,1')->name('run');
    Route::post('/cache', [MigrationController::class, 'clearCache'])->middleware('throttle:10,1')->name('cache');
    Route::post('/storage-link', [MigrationController::class, 'storageLink'])->middleware('throttle:10,1')->name('storage-link');
    Route::post('/unlock', [MigrationController::class, 'unlock'])->middleware('throttle:10,1')->name('unlock');
    Route::post('/lock', [MigrationController::class, 'lock'])->name('lock');
});
Route::redirect('/migrate', '/migration');
Route::redirect('/migrations', '/migration');

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'login'])->name('login');
    Route::post('/login', [AuthController::class, 'authenticate'])->middleware('throttle:20,1');
});
Route::get('/b/{token}', [PublicBillController::class, 'show'])
    ->where('token', '[A-Za-z0-9]{64}')->middleware('throttle:60,1')->name('bills.public');

Route::get('/r/{token}', [SmsController::class, 'publicReceipt'])
    ->where('token', '[A-Za-z0-9]{64}')->middleware(['sms-feature', 'throttle:60,1'])->name('receipts.public');

Route::middleware(['auth', 'auth.session', SaleVisibility::class])->group(function () {
    Route::middleware('sms-feature')->group(function () {
        Route::get('/sms', [SmsController::class, 'index'])->middleware('permission:sms.manage')->name('sms.index');
        Route::get('/sms/customers', [SmsController::class, 'customers'])->middleware('permission:sms.receipt')->name('sms.customers');
        Route::get('/sms/receipts/{sale}', [SmsController::class, 'receiptContext'])->middleware(['permission:sms.receipt', 'permission:sales.receipt'])->name('sms.receipt.context');
        Route::post('/sms/receipts/{sale}', [SmsController::class, 'receipt'])->middleware(['permission:sms.receipt', 'permission:sales.receipt', 'throttle:20,1'])->name('sms.receipt');
        Route::post('/sms/preview', [SmsController::class, 'preview'])->middleware('permission:sms.manage')->name('sms.preview');
        Route::post('/sms/send', [SmsController::class, 'send'])->middleware(['permission:sms.manage', 'throttle:5,1'])->name('sms.send');
    });

    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    Route::get('/documentation', [DocumentationController::class, 'index'])->name('documentation.index');
    Route::get('/documentation/{slug}', [DocumentationController::class, 'show'])->name('documentation.show');
    Route::get('/profile', [AuthController::class, 'profile'])->name('profile');
    Route::put('/profile', [AuthController::class, 'updateProfile'])->name('profile.update');
    Route::get('/', [DashboardController::class, 'index'])->middleware('permission:dashboard.view')->name('dashboard');
    Route::middleware('permission:pos.access')->prefix('pos')->name('pos.')->group(function () {
        Route::get('/', [PosController::class, 'index'])->name('index');
        Route::get('/products', [PosController::class, 'products'])->name('products');
        Route::post('/customers', [PosController::class, 'storeCustomer'])->name('customers.store');
        Route::get('/checkout-status', [PosController::class, 'checkoutStatus'])->name('checkout-status');
        Route::post('/quote', [PosController::class, 'quote'])->name('quote');
        Route::post('/complete', [PosController::class, 'complete'])->name('complete');
    });
    Route::prefix('returns')->group(function () {
        Route::post('/supplier-credit/{supplier}', [TransactionReturnController::class, 'supplierCredit'])->name('returns.supplier-credit');
        Route::get('/suppliers', [TransactionReturnController::class, 'supplierIndex'])->name('returns.suppliers');
        Route::post('/suppliers/{supplierReturn}', [TransactionReturnController::class, 'supplierTransition'])->name('returns.suppliers.update');
        Route::prefix('{kind}')->where(['kind' => 'sales|purchase'])->name('returns.')->group(function () {
            Route::get('/', [TransactionReturnController::class, 'index'])->name('index');
            Route::get('/create', [TransactionReturnController::class, 'create'])->name('create');
            Route::get('/products', [TransactionReturnController::class, 'products'])->name('products');
            Route::get('/no-receipt/products', [TransactionReturnController::class, 'noReceiptProducts'])->name('no-receipt.products');
            Route::get('/no-receipt/customers', [TransactionReturnController::class, 'noReceiptCustomers'])->name('no-receipt.customers');
            Route::get('/no-receipt/matches', [TransactionReturnController::class, 'noReceiptMatches'])->name('no-receipt.matches');
            Route::post('/draft', [TransactionReturnController::class, 'draft'])->name('draft');
            Route::post('/quote', [TransactionReturnController::class, 'quote'])->name('quote');
            Route::post('/', [TransactionReturnController::class, 'store'])->name('store');
            Route::get('/{id}/receipt', [TransactionReturnController::class, 'receipt'])->whereNumber('id')->name('receipt');
            Route::post('/{id}/cancel', [TransactionReturnController::class, 'cancel'])->whereNumber('id')->name('cancel');
            Route::get('/{id}', [TransactionReturnController::class, 'show'])->whereNumber('id')->name('show');
        });
    });
    Route::get('/sales', [SaleController::class, 'index'])->middleware('permission:sales.view')->name('sales.index');
    Route::post('/sales/privacy-view', [SaleController::class, 'privacyView'])->middleware('permission:sales.view')->name('sales.privacy-view');
    Route::get('/sales/{sale}/tax-invoice/print', [TaxInvoiceController::class, 'preview'])->name('sales.tax.preview');
    Route::get('/sales/{sale}/tax-invoice/context', [TaxInvoiceController::class, 'context'])->name('sales.tax.context');
    Route::post('/sales/{sale}/tax-invoice', [TaxInvoiceController::class, 'store'])->name('sales.tax.store');
    Route::get('/sales/{sale}/tax-invoice', [TaxInvoiceController::class, 'download'])->name('sales.tax.download');
    Route::get('/sales/{sale}/receipt', [SaleController::class, 'receipt'])->middleware('permission:sales.receipt')->name('sales.receipt');
    Route::get('/sales/{sale}/edit', [SaleController::class, 'edit'])->middleware(['permission:sales.edit', 'permission:pos.access'])->name('sales.edit');
    Route::get('/sales/{sale}/edit/products', [SaleController::class, 'editProducts'])->middleware(['permission:sales.edit', 'permission:pos.access'])->name('sales.edit.products');
    Route::post('/sales/{sale}/edit/quote', [SaleController::class, 'editQuote'])->name('sales.edit.quote');
    Route::post('/sales/{sale}/edit', [SaleController::class, 'revise'])->name('sales.revise');
    Route::get('/sales/{sale}', [SaleController::class, 'show'])->middleware('permission:sales.view')->name('sales.show');
    Route::put('/sales/{sale}', [SaleController::class, 'update'])->name('sales.update');
    Route::post('/sales/{sale}/void', [SaleController::class, 'void'])->name('sales.void');
    Route::delete('/sales/{sale}', [SaleController::class, 'destroy'])->name('sales.destroy');
    Route::post('/sales/{sale}/returns', [SaleController::class, 'returnItems'])->name('sales.returns.store');
    Route::post('/sales/{sale}/collections', [SaleController::class, 'collect'])->name('sales.collections.store');
    Route::get('/purchases', [PurchaseController::class, 'index'])->middleware('permission:purchases.view')->name('purchases.index');
    Route::get('/purchases/create', [PurchaseController::class, 'create'])->middleware('permission:purchases.create')->name('purchases.create');
    Route::get('/purchases/{purchase}/edit', [PurchaseController::class, 'edit'])->middleware('permission:purchases.edit')->name('purchases.edit');
    Route::post('/purchases', [PurchaseController::class, 'store'])->name('purchases.store');
    Route::put('/purchases/{purchase}', [PurchaseController::class, 'update'])->name('purchases.update');
    Route::get('/purchases/{purchase}', [PurchaseController::class, 'show'])->middleware('permission:purchases.view')->name('purchases.show');
    Route::delete('/purchases/{purchase}', [PurchaseController::class, 'void'])->name('purchases.destroy');
    Route::post('/purchases/{purchase}/void', [PurchaseController::class, 'void'])->name('purchases.void');
    Route::post('/purchases/{purchase}/payments', [PurchasePaymentController::class, 'store'])->name('purchases.payments.store');
    Route::post('/purchases/{purchase}/refunds', [PurchasePaymentController::class, 'refund'])->name('purchases.refunds.store');
    Route::post('/purchases/{purchase}/payment-balance', [PurchasePaymentController::class, 'balance'])->name('purchases.balance');
    Route::get('/register', [RegisterController::class, 'index'])->middleware('permission:register.view')->name('register.index');
    Route::get('/register/current-summary', [RegisterController::class, 'currentSummary'])->middleware('permission:register.view|register.close')->name('register.current-summary');
    Route::post('/register/open', [RegisterController::class, 'open'])->name('register.open');
    Route::post('/register/movement', [RegisterController::class, 'movement'])->name('register.movement');
    Route::post('/register/close', [RegisterController::class, 'close'])->name('register.close');
    Route::get('/register/{register}', [RegisterController::class, 'show'])->middleware('permission:register.view')->name('register.show');
    Route::middleware('cheque-feature')->group(function () {
        Route::get('/cheques', [ChequeController::class, 'index'])->middleware('permission:cheques.view')->name('cheques.index');
        Route::get('/cheques/create', [ChequeController::class, 'create'])->middleware('permission:cheques.create')->name('cheques.create');
        Route::post('/cheques', [ChequeController::class, 'store'])->name('cheques.store');
        Route::get('/cheques/available', [ChequeController::class, 'available'])->middleware('permission:cheques.transfer')->name('cheques.available');
        Route::get('/reports/cheques', [ChequeController::class, 'index'])->middleware('permission:cheques.view_reports')->name('cheques.report');
        Route::get('/reports/cheques/{format}', [ChequeController::class, 'export'])->whereIn('format', ['pdf', 'csv'])->middleware(['permission:cheques.view_reports', 'permission:cheques.export'])->name('cheques.export');
        Route::get('/cheques/{tab}', [ChequeController::class, 'index'])->whereIn('tab', ['received', 'issued', 'third-party', 'due-soon', 'returned'])->middleware('permission:cheques.view')->name('cheques.tab');
        Route::get('/settings/cheques', [ChequeController::class, 'settings'])->middleware('permission:cheques.manage_settings')->name('cheques.settings');
        Route::put('/settings/cheques', [ChequeController::class, 'updateSettings'])->middleware('permission:cheques.manage_settings')->name('cheques.settings.update');
        Route::post('/settings/cheques/banks', [ChequeController::class, 'bank'])->middleware('permission:cheques.manage_settings')->name('cheques.banks.store');
        Route::put('/settings/cheques/banks/{account}', [ChequeController::class, 'bankActive'])->middleware('permission:cheques.manage_settings')->name('cheques.banks.update');
        Route::get('/cheques/{cheque}/edit', [ChequeController::class, 'edit'])->whereNumber('cheque')->middleware('permission:cheques.edit')->name('cheques.edit');
        Route::put('/cheques/{cheque}', [ChequeController::class, 'update'])->whereNumber('cheque')->middleware('permission:cheques.edit')->name('cheques.update');
        Route::post('/cheques/{cheque}/return', [ChequeController::class, 'returnCheque'])->whereNumber('cheque')->name('cheques.return');
        Route::post('/cheques/{cheque}/resolve-return', [ChequeController::class, 'resolveReturn'])->whereNumber('cheque')->name('cheques.resolve-return');
        Route::get('/cheques/{cheque}', [ChequeController::class, 'show'])->whereNumber('cheque')->middleware('permission:cheques.view')->name('cheques.show');
        Route::post('/cheques/{cheque}/transfer', [ChequeController::class, 'transfer'])->middleware('permission:cheques.transfer')->name('cheques.transfer');
        Route::post('/cheques/{cheque}/reverse-transfer', [ChequeController::class, 'reverseTransfer'])->middleware('permission:cheques.reverse_transfer')->name('cheques.reverse-transfer');
        Route::post('/cheques/{cheque}/image', [ChequeController::class, 'image'])->middleware('permission:cheques.create')->name('cheques.image');
        Route::get('/cheques/{cheque}/image', [ChequeController::class, 'download'])->middleware('permission:cheques.view')->name('cheques.image.download');
        Route::post('/cheques/{cheque}/{action}', [ChequeController::class, 'action'])->whereIn('action', ['pass', 'return', 'cancel'])->name('cheques.action');
    });
    Route::middleware('barcode-feature')->group(function () {
        Route::get('/barcode', [BarcodeController::class, 'index'])->middleware('permission:barcode.view')->name('barcode.index');
        Route::get('/barcodes/print', [BarcodeController::class, 'index'])->middleware('permission:barcode.view')->name('barcode.print');
        Route::get('/barcode/products', [BarcodeController::class, 'products'])->middleware('permission:barcode.view')->name('barcode.products');
        Route::post('/barcode/generate', [BarcodeController::class, 'generate'])->middleware('permission:barcode.generate')->name('barcode.generate');
        Route::post('/barcode/products/{product}', [BarcodeController::class, 'assign'])->name('barcode.assign');
        Route::post('/barcode/preview', [BarcodeController::class, 'preview'])->name('barcode.preview');
        Route::post('/barcode/jobs', [BarcodeController::class, 'store'])->name('barcode.jobs.store');
        Route::get('/barcode/jobs/{job}', [BarcodeController::class, 'show'])->middleware('permission:barcode.print')->name('barcode.jobs.show');
        Route::get('/barcode/history', [BarcodeController::class, 'history'])->middleware('permission:barcode.view_history')->name('barcode.history');
        Route::get('/barcode/calibration', [BarcodeController::class, 'calibration'])->middleware('permission:barcode.print')->name('barcode.calibration');
        Route::get('/settings/barcode', [BarcodeController::class, 'settings'])->middleware('permission:barcode.manage_settings')->name('barcode.settings');
        Route::put('/settings/barcode', [BarcodeController::class, 'updateSettings'])->middleware('permission:barcode.manage_settings')->name('barcode.settings.update');
        Route::middleware('permission:barcode.manage_presets')->prefix('barcode/presets')->name('barcode.presets.')->group(function () {
            Route::get('/', [BarcodePresetController::class, 'index'])->name('index');
            Route::get('/create', [BarcodePresetController::class, 'edit'])->name('create');
            Route::get('/{preset}/edit', [BarcodePresetController::class, 'edit'])->name('edit');
            Route::post('/', [BarcodePresetController::class, 'store'])->name('store');
            Route::put('/{preset}', [BarcodePresetController::class, 'update'])->name('update');
            Route::post('/{preset}/duplicate', [BarcodePresetController::class, 'duplicate'])->name('duplicate');
            Route::post('/{preset}/default', [BarcodePresetController::class, 'makeDefault'])->name('default');
            Route::delete('/{preset}', [BarcodePresetController::class, 'destroy'])->name('destroy');
        });
    });
    Route::get('/settings/sms', [SmsSettingsController::class, 'edit'])->middleware(['sms-feature', 'permission:sms.settings'])->name('settings.sms');
    Route::post('/settings/sms/test', [SmsSettingsController::class, 'test'])->middleware(['sms-feature', 'permission:sms.settings', 'throttle:5,1'])->name('settings.sms.test');
    Route::put('/settings/sms', [SmsSettingsController::class, 'update'])->middleware(['sms-feature', 'permission:sms.settings'])->name('settings.sms.update');
    Route::middleware(\App\Http\Middleware\ScaleEnabled::class)->group(function () {
        Route::get('/settings/scale', [\App\Http\Controllers\ScaleController::class, 'settings'])->middleware('permission:scale.manage_settings')->name('scale.settings');
        Route::put('/settings/scale', [\App\Http\Controllers\ScaleController::class, 'update'])->middleware('permission:scale.manage_settings')->name('scale.settings.update');
        Route::post('/settings/scale/products', [\App\Http\Controllers\ScaleController::class, 'map'])->middleware('permission:scale.manage_settings')->name('scale.products.store');
        Route::delete('/settings/scale/products/{mapping}', [\App\Http\Controllers\ScaleController::class, 'unmap'])->middleware('permission:scale.manage_settings')->name('scale.products.destroy');
        Route::get('/scale/guide', [\App\Http\Controllers\ScaleController::class, 'guide'])->middleware('permission:scale.use|scale.manage_settings')->name('scale.guide');
        Route::middleware(['permission:pos.access', 'permission:scale.use'])->prefix('pos/scale')->name('scale.')->group(function () {
            Route::get('/products', [\App\Http\Controllers\ScaleController::class, 'products'])->name('products');
            Route::post('/quote', [\App\Http\Controllers\ScaleController::class, 'quote'])->name('quote');
        });
    });
    Route::get('/settings', [SettingsController::class, 'index'])->middleware('permission:settings.view')->name('settings.index');
    Route::get('/settings/{group}', [SettingsController::class, 'edit'])->name('settings.edit');
    Route::put('/settings/{group}', [SettingsController::class, 'update'])->name('settings.update');
    Route::get('/reports/expiry/pdf', [ExpiryController::class, 'index'])->defaults('format', 'pdf')->name('expiry.pdf');
    Route::get('/reports/expiry/export', [ExpiryController::class, 'index'])->defaults('format', 'csv')->name('expiry.export');
    Route::get('/reports/expiry', [ExpiryController::class, 'index'])->name('expiry.index');
    Route::put('/expiry/{layer}', [ExpiryController::class, 'layer'])->whereNumber('layer')->name('expiry.layer');
    Route::post('/expiry/{layer}/writeoff', [ExpiryController::class, 'writeoff'])->whereNumber('layer')->name('expiry.writeoff');
    Route::get('/reports', [ReportController::class, 'index'])->name('reports.index');
    Route::get('/reports/{report}/pdf', [ReportController::class, 'pdf'])->name('reports.pdf');
    Route::get('/reports/{report}/export', [ReportController::class, 'export'])->name('reports.export');
    Route::get('/reports/{report}', [ReportController::class, 'show'])->name('reports.show');
    Route::prefix('stock-adjustments')->name('adjustments.')->group(function () {
        Route::get('/', [StockBatchController::class, 'index'])->middleware('permission:stock-adjustments.view')->name('index');
        Route::get('/products', [StockBatchController::class, 'products'])->middleware('permission:stock-adjustments.create|stock-adjustments.edit')->name('products');
        Route::get('/create', [StockBatchController::class, 'create'])->middleware('permission:stock-adjustments.create')->name('create');
        Route::post('/', [StockBatchController::class, 'store'])->middleware('permission:stock-adjustments.create')->name('store');
        Route::get('/{adjustment}/edit', [StockBatchController::class, 'edit'])->middleware('permission:stock-adjustments.edit')->name('edit');
        Route::get('/{adjustment}', [StockBatchController::class, 'show'])->middleware('permission:stock-adjustments.view')->name('show');
        Route::put('/{adjustment}', [StockBatchController::class, 'update'])->middleware('permission:stock-adjustments.edit')->name('update');
        Route::delete('/{adjustment}', [StockBatchController::class, 'destroy'])->middleware('permission:stock-adjustments.delete')->name('destroy');
    });
    Route::get('/stock/{product}/adjust', [StockController::class, 'edit'])->middleware('permission:stock-adjustments.create')->name('stock.edit');
    Route::put('/stock/{product}/adjust', [StockController::class, 'update'])->name('stock.update');
    Route::post('/units/{unit}/default', [StockPriceController::class, 'defaultUnit'])->middleware(['unit-feature', 'permission:units.set_default'])->name('units.default');
    Route::put('/stock-prices/{layer}', [StockPriceController::class, 'reprice'])->middleware('permission:products.manage_prices')->name('stock-prices.update');
    Route::post('/products/arabic-name/suggest', [ProductTranslationController::class, 'suggest'])->middleware(['permission:products.create|products.edit', 'throttle:20,1'])->name('products.arabic-name.suggest');
    Route::middleware('unit-resources')->prefix('manage/{resource}')->name('manage.')->group(function () {
        Route::get('/', [ResourceController::class, 'index'])->name('index');
        Route::get('/create', [ResourceController::class, 'create'])->name('create');
        Route::post('/', [ResourceController::class, 'store'])->name('store');
        Route::get('/{id}/edit', [ResourceController::class, 'edit'])->whereNumber('id')->name('edit');
        Route::get('/{id}', [ResourceController::class, 'show'])->whereNumber('id')->name('show');
        Route::put('/{id}', [ResourceController::class, 'update'])->whereNumber('id')->name('update');
        Route::delete('/{id}', [ResourceController::class, 'destroy'])->whereNumber('id')->name('destroy');
    });

    Route::get('/manage/suppliers/{supplier}/ledger', [SupplierAccountController::class, 'ledger'])->name('manage.suppliers.ledger');

    Route::post('/manage/customers/{customer}/payments', [CustomerPaymentController::class, 'store'])->name('manage.customers.payments.store');
    Route::get('/manage/customers/{customer}/ledger', [CustomerPaymentController::class, 'ledger'])->name('manage.customers.ledger');
});

Route::middleware([HrEnabled::class, 'auth', 'auth.session'])->prefix('hr')->name('hr.')->group(function () {
    Route::get('/', [WorkforceController::class, 'index'])->middleware('permission:hr.view')->name('index');
    Route::get('/staff', [StaffController::class, 'index'])->middleware('permission:hr.staff.view')->name('staff.index');
    Route::get('/staff/create', [StaffController::class, 'create'])->middleware(['permission:hr.staff.view', 'permission:hr.staff.create'])->name('staff.create');
    Route::post('/staff', [StaffController::class, 'store'])->middleware(['permission:hr.staff.view', 'permission:hr.staff.create'])->name('staff.store');
    Route::get('/staff/{staff}/edit', [StaffController::class, 'edit'])->middleware(['permission:hr.staff.view', 'permission:hr.staff.edit'])->name('staff.edit');
    Route::put('/staff/{staff}', [StaffController::class, 'update'])->middleware(['permission:hr.staff.view', 'permission:hr.staff.edit'])->name('staff.update');
    Route::get('/staff/{staff}/ledger', [StaffController::class, 'ledger'])->middleware('permission:hr.ledger.view')->name('staff.ledger');
    Route::post('/staff/{staff}/employment', [StaffController::class, 'employment'])->middleware(['permission:hr.staff.view', 'permission:hr.staff.exit'])->name('staff.employment');
    Route::get('/staff/{staff}', [StaffController::class, 'show'])->middleware('permission:hr.staff.view')->name('staff.show');
    Route::get('/attendance', [WorkforceController::class, 'attendance'])->middleware('permission:hr.attendance.view')->name('attendance');
    Route::post('/attendance', [WorkforceController::class, 'mark'])->middleware(['permission:hr.attendance.view', 'permission:hr.attendance.mark'])->name('attendance.mark');
    Route::get('/leave', [WorkforceController::class, 'leaves'])->middleware('permission:hr.leave.view')->name('leave');
    Route::post('/leave', [WorkforceController::class, 'leaveStore'])->middleware(['permission:hr.leave.view', 'permission:hr.leave.create'])->name('leave.store');
    Route::post('/leave/{leave}/decision', [WorkforceController::class, 'decide'])->middleware(['permission:hr.leave.view', 'permission:hr.leave.approve'])->name('leave.decide');
    Route::post('/leave/{leave}/cancel', [WorkforceController::class, 'cancel'])->middleware(['permission:hr.leave.view', 'permission:hr.leave.cancel'])->name('leave.cancel');
    Route::get('/payroll', [PayrollController::class, 'index'])->middleware('permission:hr.payroll.view')->name('payroll.index');
    Route::get('/payroll/create', [PayrollController::class, 'create'])->middleware(['permission:hr.payroll.view', 'permission:hr.payroll.create'])->name('payroll.create');
    Route::post('/payroll', [PayrollController::class, 'store'])->middleware(['permission:hr.payroll.view', 'permission:hr.payroll.create'])->name('payroll.store');
    Route::post('/payroll/{payroll}/approve', [PayrollController::class, 'approve'])->middleware(['permission:hr.payroll.view', 'permission:hr.payroll.approve'])->name('payroll.approve');
    Route::post('/payroll/{payroll}/void', [PayrollController::class, 'void'])->middleware(['permission:hr.payroll.view', 'permission:hr.payroll.void'])->name('payroll.void');
    Route::get('/payroll/{payroll}/payslip', [PayrollController::class, 'payslip'])->middleware(['permission:hr.payroll.view', 'permission:hr.reports.payroll.pdf'])->name('payroll.payslip');
    Route::get('/payroll/{payroll}', [PayrollController::class, 'show'])->middleware('permission:hr.payroll.view')->name('payroll.show');
    Route::get('/payments', [PayrollController::class, 'payments'])->middleware('permission:hr.payments.view')->name('payments');
    Route::post('/payments', [PayrollController::class, 'pay'])->middleware(['permission:hr.payments.view', 'permission:hr.payments.create'])->name('payments.store');
    Route::post('/payments/{payment}/reverse', [PayrollController::class, 'reverse'])->middleware(['permission:hr.payments.view', 'permission:hr.payments.reverse'])->name('payments.reverse');
    Route::get('/setup', [WorkforceController::class, 'setup'])->middleware('permission:hr.setup.view')->name('setup');
    Route::post('/setup', [WorkforceController::class, 'setupSave'])->middleware(['permission:hr.setup.view', 'permission:hr.setup.manage'])->name('setup.save');
    Route::get('/reports', [App\Http\Controllers\Hr\ReportController::class, 'index'])->name('reports.index');
    Route::get('/reports/{kind}/{format}', [App\Http\Controllers\Hr\ReportController::class, 'show'])->where('format', 'pdf|csv')->name('reports.download');
    Route::get('/reports/{kind}', [App\Http\Controllers\Hr\ReportController::class, 'show'])->name('reports.show');
});

/*
|--------------------------------------------------------------------------
| Super Admin Panel Routes
|--------------------------------------------------------------------------
| Only accessible when SUPER_ADMIN=true in .env.
| The SuperAdminEnabled middleware returns 404 when SUPER_ADMIN=false.
| The SystemActive middleware is bypassed for all /superadmin/* routes.
*/
Route::prefix('superadmin')
    ->name('superadmin.')
    ->middleware(['superadmin.enabled'])
    ->withoutMiddleware([
        BusinessContext::class,
        DemoMode::class,
        SystemActive::class,
    ])
    ->group(function () {

        // Guest routes (showLogin directly redirects to dashboard if already logged in)
        Route::get('/login', [SuperAdminAuthController::class, 'showLogin'])->name('login');
        Route::post('/login', [SuperAdminAuthController::class, 'login'])->name('login.post')->middleware('throttle:10,1');

        // Authenticated super admin routes
        Route::middleware('auth:superadmin')->group(function () {
            Route::get('/', [SuperAdminController::class, 'dashboard'])->name('dashboard');
            Route::get('/controls', [SuperAdminController::class, 'controls'])->name('controls');
            Route::post('/controls', [SuperAdminController::class, 'saveControls'])->name('controls.save');
            Route::get('/stock', [SuperAdminController::class, 'stock'])->name('stock');
            Route::get('/inventory', [SuperAdminController::class, 'stock'])->name('inventory');
            Route::post('/stock', [SuperAdminController::class, 'saveStock'])->name('stock.save');
            Route::get('/stock/search-products', [SuperAdminController::class, 'searchProducts'])->name('stock.search-products');
            Route::post('/stock/hidden-product', [SuperAdminController::class, 'addHiddenProduct'])->name('stock.hidden-product.add');
            Route::delete('/stock/hidden-product/{id}', [SuperAdminController::class, 'removeHiddenProduct'])->name('stock.hidden-product.remove');
            Route::get('/hide-records', [SuperAdminController::class, 'hideRecords'])->name('hide-records');
            Route::post('/hide-records', [SuperAdminController::class, 'saveHideRecords'])->name('hide-records.save');
            Route::get('/hide-records/search-suppliers', [SuperAdminController::class, 'searchSuppliers'])->name('hide-records.search-suppliers');
            Route::post('/hide-records/hidden-supplier', [SuperAdminController::class, 'addHiddenSupplier'])->name('hide-records.hidden-supplier.add');
            Route::delete('/hide-records/hidden-supplier/{id}', [SuperAdminController::class, 'removeHiddenSupplier'])->name('hide-records.hidden-supplier.remove');
            Route::get('/hide-records/search-customers', [SuperAdminController::class, 'searchCustomers'])->name('hide-records.search-customers');
            Route::post('/hide-records/hidden-customer', [SuperAdminController::class, 'addHiddenCustomer'])->name('hide-records.hidden-customer.add');
            Route::delete('/hide-records/hidden-customer/{id}', [SuperAdminController::class, 'removeHiddenCustomer'])->name('hide-records.hidden-customer.remove');
            Route::get('/hide-records/search-sales', [SuperAdminController::class, 'searchSales'])->name('hide-records.search-sales');
            Route::post('/hide-records/hidden-sale', [SuperAdminController::class, 'addHiddenSale'])->name('hide-records.hidden-sale.add');
            Route::delete('/hide-records/hidden-sale/{id}', [SuperAdminController::class, 'removeHiddenSale'])->name('hide-records.hidden-sale.remove');
            Route::get('/privacy-mode', [SuperAdminController::class, 'privacyMode'])->name('privacy-mode');
            Route::post('/privacy-mode', [SuperAdminController::class, 'savePrivacyMode'])->name('privacy-mode.save');
            Route::get('/sales', [SuperAdminController::class, 'sales'])->name('sales');
            Route::get('/products', [SuperAdminController::class, 'products'])->name('products');
            Route::get('/purchases', [SuperAdminController::class, 'purchases'])->name('purchases');
            Route::get('/customers', [SuperAdminController::class, 'customers'])->name('customers');
            Route::get('/suppliers', [SuperAdminController::class, 'suppliers'])->name('suppliers');
            Route::get('/cheques', [SuperAdminController::class, 'cheques'])->name('cheques');
            Route::get('/profit', [SuperAdminController::class, 'profit'])->name('profit');
            Route::post('/toggle', [SuperAdminController::class, 'toggleSystem'])->name('toggle');
            Route::delete('/logout', [SuperAdminAuthController::class, 'logout'])->name('logout');
        });
    });

require __DIR__.'/repairs.php';

require __DIR__.'/partners.php';

require __DIR__.'/agents.php';
