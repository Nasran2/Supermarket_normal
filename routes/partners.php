<?php

use App\Http\Controllers\PartnerController;
use App\Http\Controllers\PartnerPaymentController;
use App\Http\Controllers\PartnerTransactionController;
use App\Http\Middleware\PartnerProfitEnabled;
use App\Http\Middleware\PartnersEnabled;
use Illuminate\Support\Facades\Route;

Route::middleware([PartnersEnabled::class, 'auth', 'auth.session'])->prefix('partners')->name('partners.')->group(function () {
    Route::get('/', [PartnerController::class, 'index'])->middleware('permission:partners.view')->name('index');
    Route::get('/create', [PartnerController::class, 'create'])->middleware(['permission:partners.view', 'permission:partners.create'])->name('create');
    Route::post('/', [PartnerController::class, 'store'])->middleware(['permission:partners.view', 'permission:partners.create'])->name('store');
    Route::get('/payments', [PartnerPaymentController::class, 'index'])->middleware('permission:partners.capital.view|partners.profit.view')->name('payments.index');
    Route::post('/payments', [PartnerPaymentController::class, 'store'])->middleware(['permission:partners.capital.view|partners.profit.view', 'permission:partners.capital.record|partners.profit.pay'])->name('payments.store');
    Route::get('/capital', [PartnerTransactionController::class, 'capital'])->middleware('permission:partners.capital.view')->name('capital.index');
    Route::post('/capital', [PartnerTransactionController::class, 'storeCapital'])->middleware(['permission:partners.capital.view', 'permission:partners.capital.record'])->name('capital.store');
    Route::middleware(PartnerProfitEnabled::class)->prefix('profit')->name('profit.')->group(function () {
        Route::get('/', [PartnerTransactionController::class, 'profit'])->middleware('permission:partners.profit.view')->name('index');
        Route::post('/percentages', [PartnerTransactionController::class, 'percentages'])->middleware(['permission:partners.profit.view', 'permission:partners.profit.allocate', 'permission:partners.view', 'permission:partners.edit'])->name('percentages');
        Route::post('/adjustments', [PartnerTransactionController::class, 'adjust'])->middleware(['permission:partners.profit.view', 'permission:partners.profit.allocate'])->name('adjust');
        Route::post('/allocate', [PartnerTransactionController::class, 'allocate'])->middleware(['permission:partners.profit.view', 'permission:partners.profit.allocate'])->name('allocate');
        Route::post('/payout', [PartnerTransactionController::class, 'payout'])->middleware(['permission:partners.profit.view', 'permission:partners.profit.pay'])->name('payout');
    });
    Route::get('/{partner}', [PartnerController::class, 'show'])->middleware('permission:partners.view')->whereNumber('partner')->name('show');
    Route::get('/{partner}/edit', [PartnerController::class, 'edit'])->middleware(['permission:partners.view', 'permission:partners.edit'])->whereNumber('partner')->name('edit');
    Route::put('/{partner}', [PartnerController::class, 'update'])->middleware(['permission:partners.view', 'permission:partners.edit'])->whereNumber('partner')->name('update');
    Route::post('/{partner}/deactivate', [PartnerController::class, 'deactivate'])->middleware(['permission:partners.view', 'permission:partners.deactivate'])->whereNumber('partner')->name('deactivate');
});
