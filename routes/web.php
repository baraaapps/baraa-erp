<?php

use App\Http\Controllers\DashboardController;
use Illuminate\Support\Facades\Route;

Route::get('/', [DashboardController::class, 'index'])->name('dashboard');

// Module routes — each module owns its file; required only when it exists
// so the app keeps booting while modules are still being built.
foreach (['accounting', 'inventory', 'sales', 'purchases', 'hr', 'zatca'] as $module) {
    $file = __DIR__.'/'.$module.'.php';
    if (file_exists($file)) {
        require $file;
    }
}
