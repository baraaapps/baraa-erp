<?php

namespace App\Models\Concerns;

use App\Models\AuditLog;

/**
 * يدوّن تلقائيًا في سجل التدقيق (audit_logs) عند إنشاء/تعديل/حذف أي سجل
 * من النماذج الأساسية. يُستخدم في: Invoice, JournalEntry, Product, Employee, Payroll.
 */
trait Auditable
{
    public static function bootAuditable(): void
    {
        static::created(function ($model) {
            AuditLog::record('created', $model, null, $model->getAttributes());
        });

        static::updated(function ($model) {
            $changes = $model->getChanges();
            $original = $model->getOriginal();
            // القيم القديمة للحقول التي تغيّرت فقط (بدون updated_at).
            $old = array_intersect_key($original, $changes);
            unset($old['updated_at'], $changes['updated_at']);
            if ($changes === []) {
                return;
            }
            AuditLog::record('updated', $model, $old, $changes);
        });

        static::deleted(function ($model) {
            AuditLog::record('deleted', $model, $model->getAttributes(), null);
        });
    }
}
