<?php

use App\Http\Controllers\AuthController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| المصادقة (v1.1)
|--------------------------------------------------------------------------
| تسجيل دخول/خروج بجلسات Laravel المدمجة، بدون أي حزمة خارجية.
*/

Route::get('/login', [AuthController::class, 'showLoginForm'])->name('login');
Route::post('/login', [AuthController::class, 'login'])->name('login.attempt');
Route::post('/logout', [AuthController::class, 'logout'])->name('logout')->middleware('auth');
