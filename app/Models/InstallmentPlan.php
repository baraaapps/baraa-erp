<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * خطة تقسيط فاتورة (v1.6).
 *
 * الخطة تموّل المتبقي على الفاتورة وقت إنشائها (الإجمالي − المدفوع −
 * المرتجع)، ناقص الدفعة الأولى الاختيارية التي تُسدَّد فورًا عبر
 * InvoiceService::recordPayment(). أقساطها الشهرية المتساوية مجموعها
 * يساوي total_amount بالضبط (فروقات التقريب على القسط الأخير).
 */
class InstallmentPlan extends Model
{
    use Auditable;

    protected $fillable = [
        'number',
        'invoice_id',
        'customer_id',
        'total_amount',
        'down_payment',
        'installments_count',
        'first_due_date',
        'status',
        'notes',
    ];

    protected $casts = [
        'first_due_date' => 'date',
        'total_amount' => 'decimal:2',
        'down_payment' => 'decimal:2',
    ];

    public const STATUSES = ['active' => 'نشطة', 'completed' => 'مكتملة'];

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function installments(): HasMany
    {
        return $this->hasMany(Installment::class)->orderBy('sequence');
    }

    /** المبلغ المُحصَّل من الأقساط (بدون الدفعة الأولى). */
    public function collectedAmount(): float
    {
        return round((float) $this->installments()->where('status', 'paid')->sum('amount'), 2);
    }

    /** المتبقي من الأقساط. */
    public function remainingAmount(): float
    {
        return round((float) $this->total_amount - $this->collectedAmount(), 2);
    }

    /** الأقساط المتأخرة (غير مدفوعة وتاريخ استحقاقها مضى). */
    public function overdueInstallments()
    {
        return $this->installments->filter(fn (Installment $i) => $i->isOverdue());
    }

    /** الأقساط المستحقة قريبًا (خلال 7 أيام من اليوم، غير مدفوعة وغير متأخرة). */
    public function dueSoonInstallments()
    {
        return $this->installments->filter(fn (Installment $i) => $i->isDueSoon());
    }

    public function overdueAmount(): float
    {
        return round($this->overdueInstallments()->sum(fn (Installment $i) => (float) $i->amount), 2);
    }

    public function dueSoonAmount(): float
    {
        return round($this->dueSoonInstallments()->sum(fn (Installment $i) => (float) $i->amount), 2);
    }

    /** هل اكتمل تحصيل كل الأقساط؟ */
    public function isCompleted(): bool
    {
        return $this->installments->isNotEmpty()
            && $this->installments->every(fn (Installment $i) => $i->status === 'paid');
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    /** حالة الخطة المعروضة: «متأخرة» إن كان فيها قسط متأخر. */
    public function displayStatus(): string
    {
        if ($this->status === 'completed') {
            return 'completed';
        }

        return $this->overdueInstallments()->isNotEmpty() ? 'overdue' : 'active';
    }

    public function displayStatusLabel(): string
    {
        return [
            'active' => 'نشطة',
            'completed' => 'مكتملة',
            'overdue' => 'فيها قسط متأخر',
        ][$this->displayStatus()] ?? $this->status;
    }
}
