<?php

use App\Http\Controllers\SalesController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| المبيعات (وحدة C)
|--------------------------------------------------------------------------
| العملاء، عروض الأسعار، الفواتير، والدفعات.
*/

Route::middleware(['auth', 'permission:sales.view'])->group(function () {
    // نماذج الإضافة قبل مسارات العرض حتى لا تلتقط {quotation}/{invoice} كلمة create.
    Route::middleware('permission:sales.manage')->group(function () {
        Route::get('/sales/customers/create', [SalesController::class, 'customersCreate'])->name('sales.customers.create');
        Route::post('/sales/customers', [SalesController::class, 'customersStore'])->name('sales.customers.store');
        Route::get('/sales/quotations/create', [SalesController::class, 'quotationsCreate'])->name('sales.quotations.create');
        Route::post('/sales/quotations', [SalesController::class, 'quotationsStore'])->name('sales.quotations.store');
        Route::post('/sales/quotations/{quotation}/accept', [SalesController::class, 'quotationsAccept'])->name('sales.quotations.accept');
        Route::get('/sales/invoices/create', [SalesController::class, 'invoicesCreate'])->name('sales.invoices.create');
        Route::post('/sales/invoices', [SalesController::class, 'invoicesStore'])->name('sales.invoices.store');
        Route::post('/sales/invoices/{invoice}/issue', [SalesController::class, 'invoicesIssue'])->name('sales.invoices.issue');
        Route::get('/sales/invoices/{invoice}/payments/create', [SalesController::class, 'paymentsCreate'])->name('sales.invoices.payments.create');
        Route::post('/sales/invoices/{invoice}/payments/create', [SalesController::class, 'paymentsStore'])->name('sales.invoices.payments.store');
    });

    // العملاء
    Route::get('/sales/customers', [SalesController::class, 'customers'])->name('sales.customers');
    // عروض الأسعار
    Route::get('/sales/quotations', [SalesController::class, 'quotations'])->name('sales.quotations');
    Route::get('/sales/quotations/{quotation}', [SalesController::class, 'quotationsShow'])->name('sales.quotations.show');
    // الفواتير
    Route::get('/sales/invoices', [SalesController::class, 'invoices'])->name('sales.invoices');
    Route::get('/sales/invoices/{invoice}', [SalesController::class, 'invoicesShow'])->name('sales.invoices.show');
});
