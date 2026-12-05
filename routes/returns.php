<?php

use App\Http\Controllers\ReturnsController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| المرتجعات والإشعارات (v1.3)
|--------------------------------------------------------------------------
| مرتجعات المبيعات (إشعارات دائنة) تحت صلاحيات المبيعات، ومرتجعات
| المشتريات (إشعارات مدينة) تحت صلاحيات المشتريات — لا صلاحية جديدة.
| مستند المرتجع نفسه هو الإشعار الدائن/المدين القابل للطباعة.
*/

// مرتجعات المبيعات
Route::middleware(['auth', 'permission:sales.view'])->group(function () {
    Route::middleware('permission:sales.manage')->group(function () {
        Route::get('/sales/returns/create', [ReturnsController::class, 'salesReturnsCreate'])->name('sales.returns.create');
        Route::post('/sales/returns', [ReturnsController::class, 'salesReturnsStore'])->name('sales.returns.store');
    });

    Route::get('/sales/returns', [ReturnsController::class, 'salesReturns'])->name('sales.returns');
    Route::get('/sales/returns/{salesReturn}', [ReturnsController::class, 'salesReturnsShow'])->name('sales.returns.show');
});

// مرتجعات المشتريات
Route::middleware(['auth', 'permission:purchases.view'])->group(function () {
    Route::middleware('permission:purchases.manage')->group(function () {
        Route::get('/purchases/returns/create', [ReturnsController::class, 'purchaseReturnsCreate'])->name('purchases.returns.create');
        Route::post('/purchases/returns', [ReturnsController::class, 'purchaseReturnsStore'])->name('purchases.returns.store');
    });

    Route::get('/purchases/returns', [ReturnsController::class, 'purchaseReturns'])->name('purchases.returns');
    Route::get('/purchases/returns/{purchaseReturn}', [ReturnsController::class, 'purchaseReturnsShow'])->name('purchases.returns.show');
});
