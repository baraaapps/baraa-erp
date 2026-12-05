<?php

namespace Database\Seeders;

use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Services\JournalService;
use App\Services\PurchaseService;
use App\Services\StockService;
use Illuminate\Database\Seeder;

/**
 * Purchases module seeder (spec section D).
 * Must run AFTER InventorySeeder + AccountingSeeder (DatabaseSeeder order).
 *
 * Full flow (receive + payment) needs JournalService + StockService. If those
 * parallel modules have not landed yet, the records are still created, but
 * bill 1 stays a draft instead of issued/partially-paid — re-run
 * `php artisan migrate:fresh --seed` once Accounting + Inventory exist.
 */
class PurchasesSeeder extends Seeder
{
    public function run(): void
    {
        $service = app(PurchaseService::class);
        $integrated = class_exists(JournalService::class)
            && class_exists(StockService::class)
            && class_exists(Product::class);

        $gulf = Supplier::create(['name' => 'شركة الخليج للتوريدات', 'phone' => '0112345001', 'city' => 'الرياض', 'vat_number' => '300000000000101']);
        $fajr = Supplier::create(['name' => 'مؤسسة الفجر التجارية', 'phone' => '0123456002', 'city' => 'جدة', 'vat_number' => '300000000000102']);
        Supplier::create(['name' => 'شركة التقنية الحديثة', 'phone' => '0134567003', 'city' => 'الدمام', 'vat_number' => '300000000000103']);

        $po1 = $this->makePo($service, $gulf->id, [
            ['product' => 'لابتوب HP 250', 'description' => 'لابتوب HP 250', 'quantity' => 5, 'unit_price' => 2200.00],
            ['product' => 'شاشة سامسونج 24', 'description' => 'شاشة سامسونج 24', 'quantity' => 10, 'unit_price' => 450.00],
        ]);
        $po2 = $this->makePo($service, $fajr->id, [
            ['product' => 'طابعة HP LaserJet', 'description' => 'طابعة HP LaserJet', 'quantity' => 4, 'unit_price' => 700.00],
            ['product' => 'كرسي مكتب', 'description' => 'كرسي مكتب', 'quantity' => 10, 'unit_price' => 300.00],
        ]);

        // Bill 1: received + partially paid (when integrated)
        $bill1 = $service->createBillFromPo($po1);
        if ($integrated) {
            $service->receiveBill($bill1);
            $service->recordPayment($bill1->fresh(), 8000.00, 'bank', 'TRF-SEED-1');
        }

        // Bill 2: draft
        $service->createBillFromPo($po2);
    }

    /**
     * @param array<int, array{product: string, description: string, quantity: int, unit_price: float}> $items
     */
    private function makePo(PurchaseService $service, int $supplierId, array $items): PurchaseOrder
    {
        $lines = [];
        foreach ($items as $item) {
            $productId = null;
            if (class_exists(Product::class)) {
                $productId = Product::where('name', $item['product'])->value('id');
            }
            $lines[] = [
                'product_id' => $productId,
                'description' => $item['description'],
                'quantity' => $item['quantity'],
                'unit_price' => $item['unit_price'],
            ];
        }

        $totals = $service->totals($lines);

        $order = PurchaseOrder::create([
            'number' => $service->nextPoNumber(),
            'supplier_id' => $supplierId,
            'date' => now()->format('Y-m-d'),
            'expected_date' => now()->addDays(7)->format('Y-m-d'),
            'subtotal' => $totals['subtotal'],
            'vat_amount' => $totals['vat'],
            'total' => $totals['total'],
            'status' => 'ordered',
        ]);

        foreach ($lines as $line) {
            $order->lines()->create($line);
        }

        return $order;
    }
}
