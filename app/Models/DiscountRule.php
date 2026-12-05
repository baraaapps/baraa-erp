<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DiscountRule extends Model
{
    public const TYPES = [
        'customer_percent' => 'خصم نسبة لعميل',
        'price_list_percent' => 'خصم نسبة لقائمة أسعار',
        'quantity_tier' => 'خصم شريحة كمية',
    ];

    protected $fillable = [
        'name',
        'type',
        'customer_id',
        'price_list_id',
        'product_id',
        'min_quantity',
        'percent',
        'priority',
        'is_active',
    ];

    protected $casts = [
        'percent' => 'decimal:2',
        'is_active' => 'boolean',
    ];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function priceList(): BelongsTo
    {
        return $this->belongsTo(PriceList::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? $this->type;
    }

    /** وصف النطاق (عميل / قائمة / منتج + كمية) لعرضه في القوائم. */
    public function scopeLabel(): string
    {
        return match ($this->type) {
            'customer_percent' => 'العميل: '.($this->customer->name ?? '—'),
            'price_list_percent' => 'قائمة الأسعار: '.($this->priceList->name ?? '—'),
            'quantity_tier' => ($this->product ? 'المنتج: '.$this->product->name : 'كل المنتجات')
                .' — من '.$this->min_quantity.' وحدة',
            default => '—',
        };
    }
}
