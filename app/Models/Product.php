<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Product extends Model
{
    use Auditable;
    protected $fillable = [
        'sku',
        'barcode',
        'name',
        'description',
        'category',
        'unit',
        'cost_price',
        'sale_price',
        'vat_rate',
        'reorder_level',
        'is_active',
    ];

    protected $casts = [
        'cost_price' => 'float',
        'sale_price' => 'float',
        'vat_rate' => 'float',
        'reorder_level' => 'integer',
        'is_active' => 'boolean',
    ];

    public function movements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    /**
     * Current stock: sum(in) - sum(out), optionally for one warehouse.
     */
    public function currentStock(?int $warehouseId = null): int
    {
        $query = $this->movements();

        if ($warehouseId !== null) {
            $query->where('warehouse_id', $warehouseId);
        }

        return (int) $query->selectRaw(
            "COALESCE(SUM(CASE WHEN type = 'in' THEN quantity ELSE -quantity END), 0) as stock"
        )->value('stock');
    }

    /**
     * Value of the current stock at cost price (SAR).
     */
    public function stockValue(): float
    {
        return round($this->currentStock() * (float) $this->cost_price, 2);
    }
}
