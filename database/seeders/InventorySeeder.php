<?php

namespace Database\Seeders;

use App\Models\Product;
use App\Models\Warehouse;
use App\Services\StockService;
use Illuminate\Database\Seeder;

class InventorySeeder extends Seeder
{
    /**
     * @var array<int, array{name: string, cost: float, sale: float, stock: int}>
     */
    private const PRODUCTS = [
        ['name' => 'لابتوب HP 250', 'cost' => 2200, 'sale' => 2999, 'stock' => 20],
        ['name' => 'شاشة سامسونج 24', 'cost' => 450, 'sale' => 649, 'stock' => 15],
        ['name' => 'طابعة HP LaserJet', 'cost' => 700, 'sale' => 950, 'stock' => 10],
        ['name' => 'كرسي مكتب', 'cost' => 300, 'sale' => 450, 'stock' => 25],
        ['name' => 'مكيف سبيلت 18000', 'cost' => 1400, 'sale' => 1899, 'stock' => 8],
        ['name' => 'ثلاجة صغيرة', 'cost' => 800, 'sale' => 1099, 'stock' => 6],
        ['name' => 'ماوس لاسلكي', 'cost' => 45, 'sale' => 79, 'stock' => 50],
        ['name' => 'لوحة مفاتيح', 'cost' => 80, 'sale' => 129, 'stock' => 40],
    ];

    public function run(): void
    {
        $main = Warehouse::firstOrCreate(
            ['name' => 'المستودع الرئيسي — الرياض'],
            ['city' => 'الرياض', 'is_active' => true]
        );

        Warehouse::firstOrCreate(
            ['name' => 'مستودع جدة'],
            ['city' => 'جدة', 'is_active' => true]
        );

        $stock = app(StockService::class);

        foreach (self::PRODUCTS as $index => $data) {
            $product = Product::firstOrCreate(
                ['sku' => 'PRD-'.str_pad((string) ($index + 1), 3, '0', STR_PAD_LEFT)],
                [
                    'name' => $data['name'],
                    'unit' => 'قطعة',
                    'cost_price' => $data['cost'],
                    'sale_price' => $data['sale'],
                    'vat_rate' => 15,
                    'reorder_level' => 5,
                    'is_active' => true,
                ]
            );

            if ($stock->currentStock($product->id, $main->id) === 0) {
                $stock->move(
                    $product->id,
                    $main->id,
                    $data['stock'],
                    'in',
                    'opening',
                    0,
                    $data['cost'],
                    'رصيد افتتاحي'
                );
            }
        }
    }
}
