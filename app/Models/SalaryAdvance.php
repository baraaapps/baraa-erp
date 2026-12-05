<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SalaryAdvance extends Model
{
    use Auditable;

    protected $fillable = [
        'employee_id',
        'date',
        'amount',
        'monthly_repayment',
        'reason',
        'payment_method',
        'status',
        'journal_entry_id',
    ];

    protected $casts = [
        'date' => 'date:Y-m-d',
        'amount' => 'decimal:2',
        'monthly_repayment' => 'decimal:2',
    ];

    public const STATUSES = ['active' => 'نشطة', 'repaid' => 'مسددة', 'cancelled' => 'ملغاة'];

    public const PAYMENT_METHODS = ['cash' => 'نقداً (الصندوق)', 'bank' => 'بنك (الراجحي)'];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }

    public function repayments(): HasMany
    {
        return $this->hasMany(PayrollAdvanceRepayment::class);
    }

    /** المبلغ المُسترد فعلاً عبر رواتب مدفوعة (هو ما يطابق رصيد حساب 1070). */
    public function repaidAmount(): float
    {
        return round($this->repayments()
            ->whereHas('payroll', fn ($q) => $q->where('status', 'paid'))
            ->sum('amount'), 2);
    }

    /** الرصيد المستحق على الموظف = المبلغ − ما سُدد عبر رواتب مدفوعة. */
    public function outstandingBalance(): float
    {
        return round((float) $this->amount - $this->repaidAmount(), 2);
    }

    /** المبلغ المحجوز في مسيرات مسودة (لم يُدفع بعد). */
    public function scheduledAmount(): float
    {
        return round($this->repayments()
            ->whereHas('payroll', fn ($q) => $q->where('status', 'draft'))
            ->sum('amount'), 2);
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }
}
