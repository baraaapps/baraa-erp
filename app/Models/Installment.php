<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * قسط واحد من خطة تقسيط (v1.6).
 *
 * الحالة المخزَّنة pending | paid فقط. «متأخرة» حالة محسوبة عند القراءة:
 * قسط غير مدفوع وتاريخ استحقاقه قبل اليوم — لا cron ولا تحديث دوري.
 */
class Installment extends Model
{
    protected $fillable = [
        'installment_plan_id',
        'sequence',
        'due_date',
        'amount',
        'status',
        'paid_date',
        'invoice_payment_id',
    ];

    protected $casts = [
        'due_date' => 'date',
        'paid_date' => 'date',
        'amount' => 'decimal:2',
    ];

    public function plan(): BelongsTo
    {
        return $this->belongsTo(InstallmentPlan::class, 'installment_plan_id');
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(InvoicePayment::class, 'invoice_payment_id');
    }

    /** متأخر؟ غير مدفوع وتاريخ الاستحقاق مضى. */
    public function isOverdue(?Carbon $asOf = null): bool
    {
        $asOf ??= Carbon::today();

        return $this->status === 'pending'
            && $this->due_date->copy()->startOfDay()->lt($asOf->copy()->startOfDay());
    }

    /** مستحق قريبًا؟ غير مدفوع وغير متأخر، ويستحق خلال 7 أيام (بما فيها اليوم). */
    public function isDueSoon(?Carbon $asOf = null): bool
    {
        $asOf ??= Carbon::today();
        $today = $asOf->copy()->startOfDay();
        $due = $this->due_date->copy()->startOfDay();

        return $this->status === 'pending'
            && ! $due->lt($today)
            && $due->lte($today->copy()->addDays(7));
    }

    /** الحالة المحسوبة: paid | overdue | pending. */
    public function computedStatus(?Carbon $asOf = null): string
    {
        if ($this->status === 'paid') {
            return 'paid';
        }

        return $this->isOverdue($asOf) ? 'overdue' : 'pending';
    }

    public function statusLabel(?Carbon $asOf = null): string
    {
        return [
            'paid' => 'مدفوع',
            'overdue' => 'متأخر',
            'pending' => 'مستحق',
        ][$this->computedStatus($asOf)] ?? $this->status;
    }

    public function statusBadge(?Carbon $asOf = null): string
    {
        return [
            'paid' => 'badge-green',
            'overdue' => 'badge-red',
            'pending' => 'badge-amber',
        ][$this->computedStatus($asOf)] ?? '';
    }
}
