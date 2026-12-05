<?php

use App\Http\Controllers\ZatcaController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'permission:zatca.view'])->group(function () {
    Route::get('/zatca/example', [ZatcaController::class, 'example'])->name('zatca.example');
});
