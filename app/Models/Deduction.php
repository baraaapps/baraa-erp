<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Deduction extends Model
{
    use Auditable;

    protected $fillable = [
        'employee_id',
        'type',
        'reason',
        'monthly_amount',
        'total_amount',
        'start_date',
        'end_date',
        'status',
    ];

    protected $casts = [
        'monthly_amount' => 'decimal:2',
        'total_amount' => 'decimal:2',
        'start_date' => 'date:Y-m-d',
        'end_date' => 'date:Y-m-d',
    ];

    public const TYPES = ['one_off' => 'لمرة واحدة', 'recurring' => 'متكرر شهرياً'];

    public const STATUSES = ['active' => 'نشط', 'completed' => 'مكتمل', 'cancelled' => 'ملغى'];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(PayrollDeductionItem::class);
    }

    /** المبلغ المُسترد فعلاً عبر رواتب مدفوعة. */
    public function recoveredAmount(): float
    {
        return round($this->items()
            ->whereHas('payroll', fn ($q) => $q->where('status', 'paid'))
            ->sum('amount'), 2);
    }

    /** المتبقي استرداده بعد خصم ما سُدد وما حُجز في مسيرات مسودة؛ null = بلا سقف. */
    public function remainingToRecover(): ?float
    {
        if ($this->total_amount === null) {
            return null;
        }

        $scheduled = round($this->items()
            ->whereHas('payroll', fn ($q) => $q->where('status', 'draft'))
            ->sum('amount'), 2);

        return round(max((float) $this->total_amount - $this->recoveredAmount() - $scheduled, 0), 2);
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? $this->type;
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }
}
