<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PriceList extends Model
{
    protected $fillable = ['name', 'description', 'is_active'];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function items(): HasMany
    {
        return $this->hasMany(PriceListItem::class);
    }

    public function customers(): HasMany
    {
        return $this->hasMany(Customer::class);
    }

    /** سعر المنتج في هذه القائمة، أو null إن لم يكن له سعر خاص. */
    public function priceFor(int $productId): ?float
    {
        $item = $this->items()->where('product_id', $productId)->first();

        return $item ? (float) $item->price : null;
    }
}
