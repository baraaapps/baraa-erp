<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Invoice extends Model
{
    use Auditable;
    protected $fillable = [
        'number',
        'customer_id',
        'quotation_id',
        'date',
        'due_date',
        'subtotal',
        'discount_amount',
        'vat_amount',
        'total',
        'paid_amount',
        'returned_amount',
        'status',
        'source',
        'zatca_qr',
        'notes',
    ];

    protected $casts = [
        'date' => 'date',
        'due_date' => 'date',
        'subtotal' => 'decimal:2',
        'discount_amount' => 'decimal:2',
        'vat_amount' => 'decimal:2',
        'total' => 'decimal:2',
        'paid_amount' => 'decimal:2',
        'returned_amount' => 'decimal:2',
    ];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function quotation(): BelongsTo
    {
        return $this->belongsTo(Quotation::class);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(InvoiceLine::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(InvoicePayment::class);
    }

    public function returns(): HasMany
    {
        return $this->hasMany(SalesReturn::class);
    }

    /** خطة التقسيط النشطة (أو الأحدث) لهذه الفاتورة — v1.6. */
    public function installmentPlan()
    {
        return $this->hasOne(InstallmentPlan::class)->latestOfMany();
    }

    /**
     * الصافي بعد الخصم (قبل الضريبة) = الإجمالي قبل الخصم − الخصم.
     * (v1.7: subtotal هو الإجمالي قبل الخصم؛ للفواتير بلا خصم يساوي subtotal.)
     */
    public function netSubtotal(): float
    {
        return round((float) $this->subtotal - (float) $this->discount_amount, 2);
    }

    /**
     * المتبقي على الفاتورة = الإجمالي − المدفوع − المرتجع.
     * (v1.3: المرتجعات تُخفّض المتبقي ورصيد العميل وأعمار الذمم.)
     */
    public function remaining(): float
    {
        return round((float) $this->total - (float) $this->paid_amount - (float) $this->returned_amount, 2);
    }

    /** الكمية المرتجعة من سطر فاتورة معيّن (مجموع كل المرتجعات). */
    public function returnedQuantityForLine(int $invoiceLineId): int
    {
        return (int) SalesReturnLine::where('invoice_line_id', $invoiceLineId)
            ->whereIn('sales_return_id', $this->returns()->pluck('id'))
            ->sum('quantity');
    }

    /** الكمية المتبقية القابلة للإرجاع من سطر فاتورة معيّن. */
    public function returnableQuantityForLine(InvoiceLine $line): int
    {
        return max(0, (int) $line->quantity - $this->returnedQuantityForLine((int) $line->id));
    }

    /** حالة الإرجاع: none | partial | full. */
    public function returnStatus(): string
    {
        if ((float) $this->returned_amount <= 0) {
            return 'none';
        }

        return (float) $this->returned_amount >= (float) $this->total ? 'full' : 'partial';
    }

    public function returnStatusLabel(): string
    {
        return [
            'none' => 'بدون مرتجعات',
            'partial' => 'مرتجعة جزئياً',
            'full' => 'مرتجعة بالكامل',
        ][$this->returnStatus()] ?? $this->returnStatus();
    }

    /** هل هذه فاتورة نقاط بيع؟ */
    public function isPos(): bool
    {
        return $this->source === 'pos';
    }

    public function sourceLabel(): string
    {
        return $this->isPos() ? 'نقاط بيع' : 'فاتورة عادية';
    }
}
