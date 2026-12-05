<?php

use App\Http\Controllers\DashboardController;
use Illuminate\Support\Facades\Route;

Route::get('/', [DashboardController::class, 'index'])->name('dashboard')->middleware('auth');

// Module routes — each module owns its file; required only when it exists
// so the app keeps booting while modules are still being built.
foreach (['auth', 'accounting', 'inventory', 'sales', 'purchases', 'hr', 'hr_finance', 'zatca', 'audit', 'reports', 'returns', 'assets', 'pos', 'installments', 'pricing', 'api_web', 'notifications', 'backups'] as $module) {
    $file = __DIR__.'/'.$module.'.php';
    if (file_exists($file)) {
        require $file;
    }
}
