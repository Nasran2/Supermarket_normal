<?php

use App\Http\Controllers\AgentController;
use App\Http\Controllers\AgentPaymentController;
use App\Http\Middleware\AgentsEnabled;
use Illuminate\Support\Facades\Route;

Route::middleware([AgentsEnabled::class, 'auth', 'auth.session'])->prefix('agents')->name('agents.')->group(function () {
    Route::get('/', [AgentController::class, 'index'])->middleware('permission:agents.view')->name('index');
    Route::get('/payments', [AgentPaymentController::class, 'index'])->middleware('permission:agents.commission.view')->name('payments.index');
    Route::post('/payments', [AgentPaymentController::class, 'store'])->middleware(['permission:agents.commission.view', 'permission:agents.commission.pay'])->name('payments.store');
    Route::get('/create', [AgentController::class, 'create'])->middleware(['permission:agents.view', 'permission:agents.create'])->name('create');
    Route::post('/', [AgentController::class, 'store'])->middleware(['permission:agents.view', 'permission:agents.create'])->name('store');
    Route::get('/{agent}/statement', [AgentController::class, 'statement'])->whereNumber('agent')->middleware('permission:agents.commission.view')->name('statement');
    Route::get('/{agent}', [AgentController::class, 'show'])->whereNumber('agent')->middleware('permission:agents.view')->name('show');
    Route::get('/{agent}/edit', [AgentController::class, 'edit'])->whereNumber('agent')->middleware(['permission:agents.view', 'permission:agents.edit'])->name('edit');
    Route::put('/{agent}', [AgentController::class, 'update'])->whereNumber('agent')->middleware(['permission:agents.view', 'permission:agents.edit'])->name('update');
    Route::post('/{agent}/deactivate', [AgentController::class, 'deactivate'])->whereNumber('agent')->middleware(['permission:agents.view', 'permission:agents.deactivate'])->name('deactivate');
});
