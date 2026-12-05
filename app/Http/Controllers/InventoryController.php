<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\StockMovement;
use App\Models\Warehouse;
use App\Services\StockService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class InventoryController extends Controller
{
    public function __construct(private readonly StockService $stock)
    {
    }

    public function index(): View
    {
        $products = Product::orderBy('name')->get();

        return view('inventory.products', [
            'products' => $products,
            'stockValue' => $this->stock->stockValue(),
            'lowStockCount' => $this->stock->lowStockProducts()->count(),
            'warehousesCount' => Warehouse::count(),
        ]);
    }

    public function create(): View
    {
        return view('inventory.product_form', [
            'product' => new Product(['unit' => 'قطعة', 'vat_rate' => 15, 'reorder_level' => 5, 'is_active' => true]),
            'isEdit' => false,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validateProduct($request);

        $data['is_active'] = $request->boolean('is_active');

        if (empty($data['sku'])) {
            $data['sku'] = 'PRD-'.str_pad((string) (Product::count() + 1), 4, '0', STR_PAD_LEFT);
        }

        $product = Product::create($data);

        return redirect()
            ->route('inventory.products.show', $product)
            ->with('success', 'تم إضافة المنتج «'.$product->name.'» بنجاح.');
    }

    public function show(Product $product): View
    {
        $warehouses = Warehouse::orderBy('id')->get();

        $stockPerWarehouse = $warehouses->mapWithKeys(
            fn (Warehouse $w) => [$w->id => $product->currentStock($w->id)]
        );

        $movements = $product->movements()
            ->with('warehouse')
            ->latest()
            ->paginate(20);

        return view('inventory.product_show', [
            'product' => $product,
            'warehouses' => $warehouses,
            'stockPerWarehouse' => $stockPerWarehouse,
            'totalStock' => $product->currentStock(),
            'stockValue' => $product->stockValue(),
            'movements' => $movements,
        ]);
    }

    public function edit(Product $product): View
    {
        return view('inventory.product_form', [
            'product' => $product,
            'isEdit' => true,
        ]);
    }

    public function update(Request $request, Product $product): RedirectResponse
    {
        $data = $this->validateProduct($request, $product->id);

        $data['is_active'] = $request->boolean('is_active');

        $product->update($data);

        return redirect()
            ->route('inventory.products.show', $product)
            ->with('success', 'تم تحديث المنتج «'.$product->name.'» بنجاح.');
    }

    public function warehouses(): View
    {
        $warehouses = Warehouse::orderBy('id')->get();

        return view('inventory.warehouses', [
            'warehouses' => $warehouses,
        ]);
    }

    public function movements(): View
    {
        $movements = StockMovement::with(['product', 'warehouse'])
            ->latest()
            ->paginate(25);

        return view('inventory.movements', [
            'movements' => $movements,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validateProduct(Request $request, ?int $ignoreId = null): array
    {
        return $request->validate([
            'sku' => ['nullable', 'string', 'max:50', 'unique:products,sku'.($ignoreId ? ','.$ignoreId : '')],
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'category' => ['nullable', 'string', 'max:100'],
            'unit' => ['nullable', 'string', 'max:50'],
            'cost_price' => ['required', 'numeric', 'min:0'],
            'sale_price' => ['required', 'numeric', 'min:0'],
            'vat_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'reorder_level' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
    }
}
