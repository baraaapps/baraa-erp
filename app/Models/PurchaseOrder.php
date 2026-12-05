<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PurchaseOrder extends Model
{
    public const STATUS_LABELS = [
        'draft' => 'مسودة',
        'ordered' => 'تم الطلب',
        'received' => 'تم الاستلام',
        'cancelled' => 'ملغي',
    ];

    protected $fillable = [
        'number',
        'supplier_id',
        'date',
        'expected_date',
        'subtotal',
        'vat_amount',
        'total',
        'status',
        'notes',
    ];

    protected $casts = [
        'date' => 'date',
        'expected_date' => 'date',
        'subtotal' => 'decimal:2',
        'vat_amount' => 'decimal:2',
        'total' => 'decimal:2',
    ];

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(PurchaseOrderLine::class);
    }

    public function bills(): HasMany
    {
        return $this->hasMany(SupplierBill::class);
    }

    public function statusLabel(): string
    {
        return self::STATUS_LABELS[$this->status] ?? $this->status;
    }
}
