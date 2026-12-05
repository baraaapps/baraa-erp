<?php

use App\Http\Controllers\AccountingController;
use App\Http\Controllers\ReportsController;
use Illuminate\Support\Facades\Route;

// تقارير v1.2 — كلها تحت صلاحية عرض المحاسبة (محاسب/مدير).
Route::middleware(['auth', 'permission:accounting.view'])->group(function () {
    Route::get('/reports/cash-flow', [ReportsController::class, 'cashFlow'])->name('reports.cash-flow');
    Route::get('/reports/cash-flow.csv', [ReportsController::class, 'cashFlowCsv'])->name('reports.cash-flow.csv');
    Route::get('/reports/receivables-aging', [ReportsController::class, 'receivablesAging'])->name('reports.receivables-aging');
    Route::get('/reports/receivables-aging.csv', [ReportsController::class, 'receivablesAgingCsv'])->name('reports.receivables-aging.csv');
    Route::get('/reports/payables-aging', [ReportsController::class, 'payablesAging'])->name('reports.payables-aging');
    Route::get('/reports/payables-aging.csv', [ReportsController::class, 'payablesAgingCsv'])->name('reports.payables-aging.csv');

    // تصدير CSV للتقارير المحاسبية الموجودة.
    Route::get('/reports/trial-balance.csv', [AccountingController::class, 'trialBalanceCsv'])->name('reports.trial-balance.csv');
    Route::get('/reports/profit-loss.csv', [AccountingController::class, 'profitLossCsv'])->name('reports.profit-loss.csv');
    Route::get('/reports/balance-sheet.csv', [AccountingController::class, 'balanceSheetCsv'])->name('reports.balance-sheet.csv');
});
