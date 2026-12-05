<?php

use App\Http\Controllers\PurchasesController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'permission:purchases.view'])->group(function () {
    // نماذج الإضافة قبل مسار العرض حتى لا يلتقط {order} كلمة create.
    Route::middleware('permission:purchases.manage')->group(function () {
        Route::get('/purchases/suppliers/create', [PurchasesController::class, 'suppliersCreate'])->name('purchases.suppliers.create');
        Route::post('/purchases/suppliers', [PurchasesController::class, 'suppliersStore'])->name('purchases.suppliers.store');
        Route::get('/purchases/orders/create', [PurchasesController::class, 'ordersCreate'])->name('purchases.orders.create');
        Route::post('/purchases/orders', [PurchasesController::class, 'ordersStore'])->name('purchases.orders.store');
        Route::post('/purchases/orders/{order}/to-bill', [PurchasesController::class, 'ordersToBill'])->name('purchases.orders.to-bill');
        Route::post('/purchases/bills/{bill}/receive', [PurchasesController::class, 'billsReceive'])->name('purchases.bills.receive');
        Route::get('/purchases/bills/{bill}/payments/create', [PurchasesController::class, 'paymentsCreate'])->name('purchases.bills.payments.create');
        Route::post('/purchases/bills/{bill}/payments/create', [PurchasesController::class, 'paymentsStore'])->name('purchases.bills.payments.store');
    });

    // Suppliers
    Route::get('/purchases/suppliers', [PurchasesController::class, 'suppliers'])->name('purchases.suppliers');
    // Purchase orders
    Route::get('/purchases/orders', [PurchasesController::class, 'orders'])->name('purchases.orders');
    Route::get('/purchases/orders/{order}', [PurchasesController::class, 'ordersShow'])->name('purchases.orders.show');
    // Supplier bills
    Route::get('/purchases/bills', [PurchasesController::class, 'bills'])->name('purchases.bills');
    Route::get('/purchases/bills/{bill}', [PurchasesController::class, 'billsShow'])->name('purchases.bills.show');
});
