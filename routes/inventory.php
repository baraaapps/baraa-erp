<?php

use App\Http\Controllers\InventoryController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'permission:inventory.view'])->group(function () {
    // نماذج الإضافة/التعديل قبل مسار العرض حتى لا يلتقط {product} كلمة create.
    Route::middleware('permission:inventory.manage')->group(function () {
        Route::get('/inventory/products/create', [InventoryController::class, 'create'])->name('inventory.products.create');
        Route::post('/inventory/products', [InventoryController::class, 'store'])->name('inventory.products.store');
        Route::get('/inventory/products/{product}/edit', [InventoryController::class, 'edit'])->name('inventory.products.edit');
        Route::put('/inventory/products/{product}', [InventoryController::class, 'update'])->name('inventory.products.update');
    });

    Route::get('/inventory/products', [InventoryController::class, 'index'])->name('inventory.products');
    Route::get('/inventory/products/{product}', [InventoryController::class, 'show'])->name('inventory.products.show');
    Route::get('/inventory/warehouses', [InventoryController::class, 'warehouses'])->name('inventory.warehouses');
    Route::get('/inventory/movements', [InventoryController::class, 'movements'])->name('inventory.movements');
});
