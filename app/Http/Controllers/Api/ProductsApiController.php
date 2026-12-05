<?php

namespace App\Http\Controllers\Api;

use App\Models\Product;
use App\Models\Warehouse;
use App\Services\StockService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * منتجات API (v1.9) — قراءة فقط تحت `inventory.view`، مع مستويات المخزون.
 */
class ProductsApiController extends ApiController
{
    public function index(Request $request, StockService $stock): JsonResponse
    {
        $query = Product::query();

        if ($q = $request->query('q')) {
            $query->where(function ($w) use ($q) {
                $w->where('name', 'like', '%'.$q.'%')
                    ->orWhere('sku', 'like', '%'.$q.'%')
                    ->orWhere('barcode', 'like', '%'.$q.'%');
            });
        }

        if ($request->query('category') !== null) {
            $query->where('category', $request->query('category'));
        }

        if ($request->query('is_active') !== null) {
            $query->where('is_active', $request->boolean('is_active'));
        }

        if ($request->boolean('low_stock')) {
            $lowIds = Product::query()->get()
                ->filter(fn (Product $p) => $stock->currentStock($p->id) <= $p->reorder_level)
                ->pluck('id')->all();
            $query->whereIn('id', $lowIds);
        }

        $products = $query->orderBy('name')->paginate($this->perPage($request));

        return $this->paginated($products, fn (Product $p) => $this->resource($p, $stock));
    }

    public function show(Product $product, StockService $stock): JsonResponse
    {
        return $this->ok($this->resource($product, $stock));
    }

    public static function resource(Product $product, StockService $stock): array
    {
        $warehouses = Warehouse::where('is_active', true)->orderBy('id')->get();

        $byWarehouse = $warehouses->map(fn (Warehouse $w) => [
            'warehouse_id' => $w->id,
            'warehouse_name' => $w->name,
            'quantity' => $stock->currentStock($product->id, $w->id),
        ])->values()->all();

        $total = $stock->currentStock($product->id);

        return [
            'id' => $product->id,
            'sku' => $product->sku,
            'barcode' => $product->barcode,
            'name' => $product->name,
            'description' => $product->description,
            'category' => $product->category,
            'unit' => $product->unit,
            'cost_price' => (float) $product->cost_price,
            'sale_price' => (float) $product->sale_price,
            'vat_rate' => (float) $product->vat_rate,
            'reorder_level' => (int) $product->reorder_level,
            'is_active' => (bool) $product->is_active,
            'stock_total' => $total,
            'is_low_stock' => $total <= $product->reorder_level,
            'stock_by_warehouse' => $byWarehouse,
            'created_at' => $product->created_at?->toIso8601String(),
            'updated_at' => $product->updated_at?->toIso8601String(),
        ];
    }
}
