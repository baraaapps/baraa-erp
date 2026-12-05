<?php

use App\Http\Controllers\AccountingController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'permission:accounting.view'])->group(function () {
    Route::get('/accounting', [AccountingController::class, 'index'])->name('accounting.index');
    Route::get('/accounting/journals', [AccountingController::class, 'journals'])->name('accounting.journals');
    Route::get('/accounting/journals/{entry}', [AccountingController::class, 'showJournal'])->name('accounting.journal.show');
    Route::get('/accounting/trial-balance', [AccountingController::class, 'trialBalance'])->name('accounting.trial-balance');
    Route::get('/accounting/profit-loss', [AccountingController::class, 'profitLoss'])->name('accounting.profit-loss');
    Route::get('/accounting/balance-sheet', [AccountingController::class, 'balanceSheet'])->name('accounting.balance-sheet');
});
