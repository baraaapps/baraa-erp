<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Customer extends Model
{
    protected $fillable = [
        'name',
        'phone',
        'email',
        'city',
        'vat_number',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function quotations(): HasMany
    {
        return $this->hasMany(Quotation::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    /**
     * رصيد العميل = مجموع الفواتير الصادرة (غير المسودات) − مجموع المدفوع.
     */
    public function balance(): float
    {
        $issued = $this->invoices()
            ->whereIn('status', ['issued', 'partially_paid', 'paid', 'overdue']);

        $total = (float) $issued->sum('total');
        $paid = (float) $issued->sum('paid_amount');

        return round($total - $paid, 2);
    }
}
