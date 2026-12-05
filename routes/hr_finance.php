<?php

use App\Http\Controllers\HrFinanceController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'permission:hr.view'])->group(function () {
    Route::middleware('permission:hr.manage')->group(function () {
        Route::get('/hr/advances/create', [HrFinanceController::class, 'createAdvance'])->name('hr.advances.create');
        Route::post('/hr/advances', [HrFinanceController::class, 'storeAdvance'])->name('hr.advances.store');
        Route::post('/hr/advances/{advance}/cancel', [HrFinanceController::class, 'cancelAdvance'])->name('hr.advances.cancel');
        Route::get('/hr/deductions/create', [HrFinanceController::class, 'createDeduction'])->name('hr.deductions.create');
        Route::post('/hr/deductions', [HrFinanceController::class, 'storeDeduction'])->name('hr.deductions.store');
        Route::post('/hr/deductions/{deduction}/cancel', [HrFinanceController::class, 'cancelDeduction'])->name('hr.deductions.cancel');
        Route::post('/hr/employees/{employee}/eosb/settle', [HrFinanceController::class, 'settleEosb'])->name('hr.eosb.settle');
    });

    Route::get('/hr/advances', [HrFinanceController::class, 'advances'])->name('hr.advances');
    Route::get('/hr/advances/{advance}', [HrFinanceController::class, 'showAdvance'])->name('hr.advances.show');
    Route::get('/hr/deductions', [HrFinanceController::class, 'deductions'])->name('hr.deductions');
    Route::get('/hr/employees/{employee}/eosb', [HrFinanceController::class, 'eosbShow'])->name('hr.eosb.show');
});
