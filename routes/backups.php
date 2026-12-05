<?php

use App\Http\Controllers\BackupsController;
use Illuminate\Support\Facades\Route;

// النسخ الاحتياطي والاستعادة (v1.11) — للمدير فقط (صلاحية backups.manage).
Route::middleware(['auth', 'permission:backups.manage'])->group(function () {
    Route::get('/backups', [BackupsController::class, 'index'])->name('backups.index');
    Route::post('/backups/download', [BackupsController::class, 'download'])->name('backups.download');
    Route::get('/backups/{filename}/download', [BackupsController::class, 'downloadStored'])->name('backups.download-stored');
    Route::get('/backups/restore', [BackupsController::class, 'restoreForm'])->name('backups.restore');
    Route::post('/backups/restore', [BackupsController::class, 'restoreUpload'])->name('backups.restore.upload');
    Route::post('/backups/restore/confirm', [BackupsController::class, 'restoreConfirm'])->name('backups.restore.confirm');
});
