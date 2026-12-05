<?php

use App\Http\Controllers\AuditController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| سجل التدقيق (v1.1)
|--------------------------------------------------------------------------
| عرض أحداث الإنشاء/التعديل/الحذف مع فلاتر — للمدير والمحاسب فقط.
*/

Route::middleware(['auth', 'permission:audit.view'])->group(function () {
    Route::get('/audit-logs', [AuditController::class, 'index'])->name('audit.index');
});
