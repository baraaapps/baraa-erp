<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SupplierBill extends Model
{
    public const STATUS_LABELS = [
        'draft' => 'مسودة',
        'issued' => 'صادرة',
        'partially_paid' => 'مدفوعة جزئياً',
        'paid' => 'مدفوعة',
    ];

    protected $fillable = [
        'number',
        'supplier_id',
        'purchase_order_id',
        'date',
        'due_date',
        'subtotal',
        'vat_amount',
        'total',
        'paid_amount',
        'returned_amount',
        'status',
        'notes',
    ];

    protected $casts = [
        'date' => 'date',
        'due_date' => 'date',
        'subtotal' => 'decimal:2',
        'vat_amount' => 'decimal:2',
        'total' => 'decimal:2',
        'paid_amount' => 'decimal:2',
        'returned_amount' => 'decimal:2',
    ];

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(BillLine::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(SupplierPayment::class);
    }

    public function returns(): HasMany
    {
        return $this->hasMany(PurchaseReturn::class);
    }

    /** المتبقي = الإجمالي − المدفوع − المرتجع (v1.3). */
    public function remaining(): float
    {
        return round((float) $this->total - (float) $this->paid_amount - (float) $this->returned_amount, 2);
    }

    /** الكمية المرتجعة من سطر فاتورة مورد معيّن. */
    public function returnedQuantityForLine(int $billLineId): int
    {
        return (int) PurchaseReturnLine::where('bill_line_id', $billLineId)
            ->whereIn('purchase_return_id', $this->returns()->pluck('id'))
            ->sum('quantity');
    }

    /** الكمية المتبقية القابلة للإرجاع من سطر فاتورة مورد معيّن. */
    public function returnableQuantityForLine(BillLine $line): int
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

    public function statusLabel(): string
    {
        return self::STATUS_LABELS[$this->status] ?? $this->status;
    }
}
