<?php

use App\Http\Controllers\AssetsController;
use Illuminate\Support\Facades\Route;

// سجل الأصول الثابتة (v1.4): القراءة تحت accounting.view، والكتابة
// (إضافة/ترحيل إهلاك/استبعاد) تحت accounting.manage. مجموعة الكتابة
// مسجَّلة أولًا حتى لا يلتقط مسار /assets/create معامل {asset}.
Route::middleware(['auth', 'permission:accounting.manage'])->group(function () {
    Route::get('/assets/create', [AssetsController::class, 'create'])->name('assets.create');
    Route::post('/assets', [AssetsController::class, 'store'])->name('assets.store');
    Route::post('/assets/depreciate', [AssetsController::class, 'runDepreciation'])->name('assets.depreciate');
    Route::post('/assets/{asset}/dispose', [AssetsController::class, 'dispose'])->name('assets.dispose');
});

Route::middleware(['auth', 'permission:accounting.view'])->group(function () {
    Route::get('/assets', [AssetsController::class, 'index'])->name('assets.index');
    Route::get('/assets/{asset}', [AssetsController::class, 'show'])->name('assets.show');
});
