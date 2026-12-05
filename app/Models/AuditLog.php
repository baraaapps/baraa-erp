<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Schema;

class AuditLog extends Model
{
    protected $fillable = [
        'user_id',
        'action',
        'model_type',
        'model_id',
        'old_values',
        'new_values',
        'ip',
    ];

    protected $casts = [
        'old_values' => 'array',
        'new_values' => 'array',
    ];

    public const ACTIONS = [
        'created' => 'إنشاء',
        'updated' => 'تعديل',
        'deleted' => 'حذف',
    ];

    /** أسماء عربية مختصرة للنماذج الخاضعة للتدقيق. */
    public const MODEL_LABELS = [
        Invoice::class => 'فاتورة مبيعات',
        JournalEntry::class => 'قيد يومي',
        Product::class => 'منتج',
        Employee::class => 'موظف',
        Payroll::class => 'راتب',
        SalesReturn::class => 'مرتجع مبيعات (إشعار دائن)',
        PurchaseReturn::class => 'مرتجع مشتريات (إشعار مدين)',
        FixedAsset::class => 'أصل ثابت',
        InstallmentPlan::class => 'خطة تقسيط',
        SalaryAdvance::class => 'سلفة راتب',
        Deduction::class => 'خصم من راتب',
        EndOfServiceSettlement::class => 'تسوية نهاية خدمة',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function actionLabel(): string
    {
        return self::ACTIONS[$this->action] ?? $this->action;
    }

    public function modelLabel(): string
    {
        return self::MODEL_LABELS[$this->model_type] ?? class_basename($this->model_type ?? '');
    }

    /**
     * يسجّل حدث تدقيق واحد. آمن للاستدعاء من الـ seeders ومن الكونسول:
     * لا يسجّل شيئًا إن لم يكن جدول audit_logs موجودًا بعد.
     */
    public static function record(string $action, Model $model, ?array $oldValues = null, ?array $newValues = null): ?self
    {
        if (! Schema::hasTable('audit_logs')) {
            return null;
        }

        try {
            $ip = request()->ip();
        } catch (\Throwable) {
            $ip = null;
        }

        return self::create([
            'user_id' => auth()->id(),
            'action' => $action,
            'model_type' => $model::class,
            'model_id' => $model->getKey(),
            'old_values' => $oldValues,
            'new_values' => $newValues,
            'ip' => $ip,
        ]);
    }
}
