<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Promotion extends Model
{
    protected $fillable = [
        'name',
        'percent',
        'start_date',
        'end_date',
        'product_id',
        'is_active',
    ];

    protected $casts = [
        'percent' => 'decimal:2',
        'start_date' => 'date',
        'end_date' => 'date',
        'is_active' => 'boolean',
    ];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** هل العرض ساري في التاريخ المعطى (الافتراضي: اليوم)؟ */
    public function isActive(?Carbon $date = null): bool
    {
        $date = ($date ?? now())->startOfDay();

        return (bool) $this->is_active
            && $date->gte($this->start_date->copy()->startOfDay())
            && $date->lte($this->end_date->copy()->startOfDay());
    }

    /** حالة العرض للعرض: ساري / قادم / منتهي / متوقف. */
    public function statusLabel(?Carbon $date = null): string
    {
        $date = ($date ?? now())->startOfDay();

        if (! $this->is_active) {
            return 'متوقف';
        }
        if ($date->lt($this->start_date->copy()->startOfDay())) {
            return 'قادم';
        }
        if ($date->gt($this->end_date->copy()->startOfDay())) {
            return 'منتهي';
        }

        return 'ساري';
    }

    public function statusBadge(?Carbon $date = null): string
    {
        return match ($this->statusLabel($date)) {
            'ساري' => 'badge-green',
            'قادم' => 'badge-blue',
            'منتهي' => 'badge-gray',
            default => 'badge-red',
        };
    }

    public function scopeLabel(): string
    {
        return $this->product ? 'المنتج: '.$this->product->name : 'كل المنتجات';
    }
}
