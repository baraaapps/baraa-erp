<?php

use App\Http\Controllers\NotificationsController;
use Illuminate\Support\Facades\Route;

// مركز الإشعارات (v1.10) — auth فقط؛ النطاق يُفرض من المستلِم
// (كل مستخدم يرى صفه فقط)، فلا حاجة لصلاحية جديدة.
Route::middleware(['auth'])->group(function () {
    Route::get('/notifications', [NotificationsController::class, 'index'])->name('notifications.index');
    Route::post('/notifications/scan', [NotificationsController::class, 'scan'])->name('notifications.scan');
    Route::post('/notifications/read-all', [NotificationsController::class, 'markAllRead'])->name('notifications.read-all');
    Route::get('/notifications/{notification}/go', [NotificationsController::class, 'go'])->name('notifications.go');
    Route::post('/notifications/{notification}/read', [NotificationsController::class, 'markRead'])->name('notifications.read');
});
