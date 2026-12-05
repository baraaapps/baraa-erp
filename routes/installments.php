<?php

use App\Http\Controllers\InstallmentsController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| التقسيط (v1.6)
|--------------------------------------------------------------------------
| خطط تقسيط الفواتير وتحصيل الأقساط — تحت صلاحيات المبيعات الموجودة
| (sales.view للقراءة، sales.manage للإنشاء والتحصيل)؛ لا صلاحية جديدة.
*/

Route::middleware(['auth', 'permission:sales.view'])->group(function () {
    Route::middleware('permission:sales.manage')->group(function () {
        Route::get('/installments/create', [InstallmentsController::class, 'create'])->name('installments.create');
        Route::post('/installments', [InstallmentsController::class, 'store'])->name('installments.store');
        Route::post('/installments/{installment}/collect', [InstallmentsController::class, 'collect'])->name('installments.collect');
    });

    Route::get('/installments', [InstallmentsController::class, 'index'])->name('installments.index');
    Route::get('/installments/{plan}', [InstallmentsController::class, 'show'])->name('installments.show');
});
