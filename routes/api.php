<?php

use App\Http\Controllers\Api\CustomersApiController;
use App\Http\Controllers\Api\EmployeesApiController;
use App\Http\Controllers\Api\InvoicesApiController;
use App\Http\Controllers\Api\ProductsApiController;
use App\Http\Controllers\Api\StockApiController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| واجهة برمجة التطبيقات REST — الإصدار الأول (v1.9)
|--------------------------------------------------------------------------
| تُسجَّل من bootstrap/app.php تحت البادئة /api مع مجموعة وسيط `api`.
| كل المسارات هنا تحت `api.token` (مصادقة بالرمز + حد 60 طلبًا/دقيقة
| لكل رمز)، ثم `permission:...` — نفس صلاحيات الويب بالضبط، فيُطبَّق
| نموذج الأدوار والصلاحيات (v1.1) على الـ API كما على الويب.
*/

Route::prefix('v1')->middleware('api.token')->group(function () {
    // المبيعات — قراءة
    Route::middleware('permission:sales.view')->group(function () {
        Route::get('/customers', [CustomersApiController::class, 'index'])->name('api.v1.customers.index');
        Route::get('/customers/{customer}', [CustomersApiController::class, 'show'])->name('api.v1.customers.show');
        Route::get('/invoices', [InvoicesApiController::class, 'index'])->name('api.v1.invoices.index');
        Route::get('/invoices/{invoice}', [InvoicesApiController::class, 'show'])->name('api.v1.invoices.show');
    });

    // المبيعات — كتابة
    Route::middleware('permission:sales.manage')->group(function () {
        Route::post('/customers', [CustomersApiController::class, 'store'])->name('api.v1.customers.store');
        Route::match(['put', 'patch'], '/customers/{customer}', [CustomersApiController::class, 'update'])->name('api.v1.customers.update');
        Route::post('/invoices', [InvoicesApiController::class, 'store'])->name('api.v1.invoices.store');
        Route::post('/invoices/{invoice}/issue', [InvoicesApiController::class, 'issue'])->name('api.v1.invoices.issue');
        Route::post('/invoices/{invoice}/payments', [InvoicesApiController::class, 'recordPayment'])->name('api.v1.invoices.payments.store');
    });

    // المخزون — قراءة
    Route::middleware('permission:inventory.view')->group(function () {
        Route::get('/products', [ProductsApiController::class, 'index'])->name('api.v1.products.index');
        Route::get('/products/{product}', [ProductsApiController::class, 'show'])->name('api.v1.products.show');
        Route::get('/stock', [StockApiController::class, 'levels'])->name('api.v1.stock.index');
        Route::get('/stock/movements', [StockApiController::class, 'movements'])->name('api.v1.stock.movements');
    });

    // الموارد البشرية — قراءة
    Route::middleware('permission:hr.view')->group(function () {
        Route::get('/employees', [EmployeesApiController::class, 'index'])->name('api.v1.employees.index');
        Route::get('/employees/{employee}', [EmployeesApiController::class, 'show'])->name('api.v1.employees.show');
    });
});
