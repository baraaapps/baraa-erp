<?php

namespace App\Services;

use App\Models\Product;
use App\Models\StockMovement;
use Illuminate\Database\Eloquent\Collection;
use InvalidArgumentException;

class StockService
{
    public function move(
        int $productId,
        int $warehouseId,
        int $quantity,
        string $type,
        string $referenceType,
        int $referenceId,
        ?float $unitCost = null,
        ?string $notes = null
    ): StockMovement {
        if (! in_array($type, ['in', 'out'], true)) {
            throw new InvalidArgumentException('نوع الحركة يجب أن يكون in أو out.');
        }

        if ($quantity <= 0) {
            throw new InvalidArgumentException('الكمية يجب أن تكون أكبر من صفر.');
        }

        if ($type === 'out' && $this->currentStock($productId, $warehouseId) - $quantity < 0) {
            throw new InvalidArgumentException('الكمية المطلوبة تتجاوز المخزون المتاح في هذا المستودع.');
        }

        return StockMovement::create([
            'product_id' => $productId,
            'warehouse_id' => $warehouseId,
            'type' => $type,
            'quantity' => $quantity,
            'unit_cost' => $unitCost !== null ? round($unitCost, 2) : null,
            'reference_type' => $referenceType,
            'reference_id' => $referenceId,
            'notes' => $notes,
        ]);
    }

    public function currentStock(int $productId, ?int $warehouseId = null): int
    {
        $query = StockMovement::where('product_id', $productId);

        if ($warehouseId !== null) {
            $query->where('warehouse_id', $warehouseId);
        }

        return (int) $query->selectRaw(
            "COALESCE(SUM(CASE WHEN type = 'in' THEN quantity ELSE -quantity END), 0) as stock"
        )->value('stock');
    }

    public function stockValue(): float
    {
        $total = 0.0;

        foreach (Product::all() as $product) {
            $total += $this->currentStock($product->id) * (float) $product->cost_price;
        }

        return round($total, 2);
    }

    public function lowStockProducts(): Collection
    {
        return Product::where('is_active', true)->get()->filter(
            fn (Product $product) => $this->currentStock($product->id) <= $product->reorder_level
        )->values();
    }
}
