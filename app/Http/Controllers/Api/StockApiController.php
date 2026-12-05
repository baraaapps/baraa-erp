<?php

namespace App\Http\Controllers\Api;

use App\Models\Product;
use App\Models\StockMovement;
use App\Models\Warehouse;
use App\Services\StockService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * مخزون API (v1.9) — قراءة فقط تحت `inventory.view`.
 * مستويات حالية لكل منتج × مستودع، وقائمة حركات المخزون.
 */
class StockApiController extends ApiController
{
    public function levels(Request $request, StockService $stock): JsonResponse
    {
        $products = Product::query()
            ->when($request->query('product_id') !== null, fn ($q) => $q->where('id', (int) $request->query('product_id')))
            ->orderBy('name')->get();

        $warehouses = Warehouse::where('is_active', true)
            ->when($request->query('warehouse_id') !== null, fn ($q) => $q->where('id', (int) $request->query('warehouse_id')))
            ->orderBy('id')->get();

        $rows = collect();
        foreach ($products as $product) {
            foreach ($warehouses as $warehouse) {
                $qty = $stock->currentStock($product->id, $warehouse->id);
                $rows->push([
                    'product_id' => $product->id,
                    'sku' => $product->sku,
                    'product_name' => $product->name,
                    'warehouse_id' => $warehouse->id,
                    'warehouse_name' => $warehouse->name,
                    'quantity' => $qty,
                    'reorder_level' => (int) $product->reorder_level,
                    'is_low' => $qty <= $product->reorder_level,
                ]);
            }
        }

        $perPage = $this->perPage($request);
        $page = max(1, (int) $request->query('page', 1));
        $paginator = new LengthAwarePaginator(
            $rows->forPage($page, $perPage)->values(),
            $rows->count(),
            $perPage,
            $page,
            ['path' => $request->url(), 'query' => $request->query()],
        );

        return $this->paginated($paginator, fn (array $row) => $row);
    }

    public function movements(Request $request): JsonResponse
    {
        $query = StockMovement::with(['product', 'warehouse']);

        if ($request->query('product_id') !== null) {
            $query->where('product_id', (int) $request->query('product_id'));
        }

        if ($request->query('warehouse_id') !== null) {
            $query->where('warehouse_id', (int) $request->query('warehouse_id'));
        }

        if ($request->query('type') !== null) {
            $query->where('type', $request->query('type'));
        }

        if ($request->query('date_from') !== null) {
            $query->whereDate('created_at', '>=', $request->query('date_from'));
        }

        if ($request->query('date_to') !== null) {
            $query->whereDate('created_at', '<=', $request->query('date_to'));
        }

        return $this->paginated(
            $query->orderByDesc('created_at')->orderByDesc('id')->paginate($this->perPage($request)),
            fn (StockMovement $m) => [
                'id' => $m->id,
                'product_id' => $m->product_id,
                'product_name' => $m->product?->name,
                'sku' => $m->product?->sku,
                'warehouse_id' => $m->warehouse_id,
                'warehouse_name' => $m->warehouse?->name,
                'type' => $m->type,
                'type_label' => $m->type === 'in' ? 'وارد' : 'صادر',
                'quantity' => (int) $m->quantity,
                'unit_cost' => $m->unit_cost !== null ? (float) $m->unit_cost : null,
                'reference_type' => $m->reference_type,
                'reference_id' => $m->reference_id,
                'notes' => $m->notes,
                'created_at' => $m->created_at?->toIso8601String(),
            ],
        );
    }
}
