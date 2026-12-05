<?php

use App\Http\Controllers\ZatcaController;
use Illuminate\Support\Facades\Route;

Route::get('/zatca/example', [ZatcaController::class, 'example'])->name('zatca.example');
