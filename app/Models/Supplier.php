<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Supplier extends Model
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

    public function purchaseOrders(): HasMany
    {
        return $this->hasMany(PurchaseOrder::class);
    }

    public function bills(): HasMany
    {
        return $this->hasMany(SupplierBill::class);
    }

    /**
     * رصيد المورد (ما نستحقه له) = فواتيره الصادرة − المدفوع − المرتجع.
     * (v1.3.)
     */
    public function balance(): float
    {
        $issued = $this->bills()
            ->whereIn('status', ['issued', 'partially_paid', 'paid']);

        $total = (float) $issued->sum('total');
        $paid = (float) $issued->sum('paid_amount');
        $returned = (float) $issued->sum('returned_amount');

        return round($total - $paid - $returned, 2);
    }
}
