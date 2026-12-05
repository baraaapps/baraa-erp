<?php

namespace App\Http\Controllers;

use App\Services\BackupService;
use Illuminate\Http\Request;
use InvalidArgumentException;
use RuntimeException;

/**
 * النسخ الاحتياطي والاستعادة (v1.11) — للمدير فقط (صلاحية backups.manage).
 * ملفات النسخ خارج الجذر العام (storage/app/backups).
 */
class BackupsController extends Controller
{
    public function __construct(protected BackupService $backups)
    {
    }

    /** سجل النسخ الاحتياطية + زر التنزيل بنقرة واحدة. */
    public function index()
    {
        return view('backups.index', [
            'backups' => $this->backups->listBackups(),
        ]);
    }

    /** إنشاء نسخة احتياطية وتنزيلها فورًا (وتُسجَّل في السجل). */
    public function download()
    {
        $path = $this->backups->createBackup(auth()->user(), 'manual');

        return response()->download($path, basename($path), [
            'Content-Type' => 'application/sql',
        ]);
    }

    /** تنزيل نسخة سابقة من السجل. */
    public function downloadStored(string $filename)
    {
        $path = $this->backups->backupPath($filename);
        if ($path === null) {
            abort(404, 'ملف النسخة غير موجود.');
        }

        return response()->download($path, $filename, [
            'Content-Type' => 'application/sql',
        ]);
    }

    /** نموذج رفع نسخة للاستعادة. */
    public function restoreForm()
    {
        return view('backups.restore');
    }

    /** فحص الملف المرفوع وعرض شاشة التأكيد (خطوة أولى). */
    public function restoreUpload(Request $request)
    {
        $request->validate([
            'backup_file' => ['required', 'file', 'max:51200'],
        ], [
            'backup_file.required' => 'اختر ملف النسخة الاحتياطية أولًا.',
            'backup_file.max' => 'حجم الملف أكبر من الحد المسموح (50 م.ب).',
        ]);

        try {
            $info = $this->backups->inspectUpload($request->file('backup_file'));
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['backup_file' => $e->getMessage()])->withInput();
        }

        return view('backups.confirm', ['info' => $info]);
    }

    /**
     * تأكيد الاستعادة (خطوة ثانية): يجب كتابة كلمة «استعادة».
     * تُنشأ نسخة أمان تلقائيًا قبل تطبيق النسخة.
     */
    public function restoreConfirm(Request $request)
    {
        $request->validate([
            'token' => ['required', 'string'],
            'confirmation' => ['required', 'string'],
        ], [
            'confirmation.required' => 'اكتب كلمة التأكيد «استعادة» للمتابعة.',
        ]);

        if (trim($request->input('confirmation')) !== BackupService::CONFIRM_WORD) {
            return back()->withErrors([
                'confirmation' => 'كلمة التأكيد غير صحيحة — اكتب «'.BackupService::CONFIRM_WORD.'» بالضبط.',
            ])->withInput();
        }

        $tmpPath = $this->backups->tmpPathForToken($request->input('token'));
        if ($tmpPath === null) {
            return redirect()->route('backups.restore')
                ->withErrors(['backup_file' => 'انتهت صلاحية ملف الاستعادة المؤقت — ارفع الملف من جديد.']);
        }

        $kind = str_ends_with($tmpPath, '.sqlite') ? 'sqlite' : 'sql';
        try {
            $safety = $this->backups->restore($tmpPath, $kind, auth()->user());
        } catch (InvalidArgumentException|RuntimeException $e) {
            return redirect()->route('backups.restore')->withErrors(['backup_file' => $e->getMessage()]);
        } finally {
            @unlink($tmpPath);
        }

        return redirect()->route('dashboard')->with(
            'success',
            'تمت الاستعادة بنجاح وعادت البيانات كما كانت في النسخة. نسخة أمان من بياناتك السابقة محفوظة باسم '.$safety.' — تجدها في سجل النسخ الاحتياطية.'
        );
    }
}
