<?php

use App\Http\Controllers\ApiTokensController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| واجهة برمجة التطبيقات — صفحات الويب (v1.9)
|--------------------------------------------------------------------------
| إدارة رموز API الشخصية + صفحة التوثيق. أي مستخدم مسجّل يدير رموزه
| الخاصة (لا حاجة لصلاحية إضافية — الرمز يرث صلاحيات صاحبه).
*/

Route::middleware('auth')->group(function () {
    Route::get('/api-tokens', [ApiTokensController::class, 'index'])->name('api.tokens');
    Route::post('/api-tokens', [ApiTokensController::class, 'store'])->name('api.tokens.store');
    Route::post('/api-tokens/{token}/revoke', [ApiTokensController::class, 'revoke'])->name('api.tokens.revoke');
    Route::get('/api-docs', [ApiTokensController::class, 'docs'])->name('api.docs');
});
