<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\BillLine;
use App\Models\JournalLine;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\SupplierBill;
use App\Models\Warehouse;
use App\Services\JournalService;
use App\Services\PurchaseService;
use App\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\TestCase;

class PurchaseFlowTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Integration with the Accounting + Inventory modules (parallel work).
     * Until their services, models and tables exist the service-level flow
     * cannot run; the coordinator re-runs these tests after integration.
     */
    private function requiresIntegration(): void
    {
        if (! class_exists(JournalService::class)
            || ! class_exists(StockService::class)
            || ! class_exists(Account::class)
            || ! class_exists(Product::class)
            || ! class_exists(Warehouse::class)) {
            $this->markTestSkipped('بانتظار وحدتي المحاسبة (JournalService) والمخزون (StockService) — التكامل لم يكتمل بعد.');
        }
    }

    private function seedAccounts(): void
    {
        foreach ([
            ['1010', 'الصندوق', 'asset'],
            ['1020', 'البنك — الراجحي', 'asset'],
            ['1040', 'المخزون', 'asset'],
            ['1060', 'ضريبة قيمة مضافة مدخلة', 'asset'],
            ['2010', 'الموردون', 'liability'],
        ] as [$code, $name, $type]) {
            Account::create(['code' => $code, 'name' => $name, 'type' => $type]);
        }
    }

    public function test_po_to_bill_receive_adds_stock_and_balanced_journal(): void
    {
        $this->requiresIntegration();
        $this->seedAccounts();

        $warehouse = Warehouse::create(['name' => 'المستودع الرئيسي — الرياض', 'city' => 'الرياض', 'is_active' => true]);
        $product = Product::create([
            'sku' => 'LAP-001', 'name' => 'لابتوب HP 250',
            'cost_price' => 2200, 'sale_price' => 2999, 'reorder_level' => 5, 'is_active' => true,
        ]);
        $supplier = Supplier::create(['name' => 'شركة الخليج للتوريدات', 'city' => 'الرياض']);

        $service = app(PurchaseService::class);
        $totals = $service->totals([['quantity' => 5, 'unit_price' => 2200.00]]);

        $order = PurchaseOrder::create([
            'number' => 'PO-2026-0001',
            'supplier_id' => $supplier->id,
            'date' => '2026-12-05',
            'subtotal' => $totals['subtotal'],
            'vat_amount' => $totals['vat'],
            'total' => $totals['total'],
            'status' => 'draft',
        ]);
        $order->lines()->create([
            'product_id' => $product->id, 'description' => 'لابتوب HP 250',
            'quantity' => 5, 'unit_price' => 2200.00,
        ]);

        $bill = $service->createBillFromPo($order);

        $this->assertEquals('draft', $bill->status);
        $this->assertTrue(str_starts_with($bill->number, 'BILL-'));
        $this->assertEquals(11000.00, (float) $bill->subtotal);
        $this->assertEquals(1650.00, (float) $bill->vat_amount);
        $this->assertEquals(12650.00, (float) $bill->total);
        $this->assertCount(1, $bill->lines);

        $service->receiveBill($bill);

        $this->assertEquals('issued', $bill->fresh()->status);
        $this->assertEquals(5, app(StockService::class)->currentStock($product->id, $warehouse->id));

        // Balanced journal: Dr 1040 11000 / Dr 1060 1650 / Cr 2010 12650
        $lines = JournalLine::with('account')->get();
        $this->assertEquals((float) $lines->sum('debit'), (float) $lines->sum('credit'));
        $this->assertEquals(11000.00, (float) $lines->where('account.code', '1040')->sum('debit'));
        $this->assertEquals(1650.00, (float) $lines->where('account.code', '1060')->sum('debit'));
        $this->assertEquals(12650.00, (float) $lines->where('account.code', '2010')->sum('credit'));

        // Receiving the same bill again must throw
        $this->expectException(InvalidArgumentException::class);
        $service->receiveBill($bill->fresh());
    }

    public function test_receive_without_lines_throws(): void
    {
        $this->requiresIntegration();
        $this->seedAccounts();

        $supplier = Supplier::create(['name' => 'مؤسسة الفجر التجارية', 'city' => 'جدة']);
        $service = app(PurchaseService::class);

        $emptyBill = SupplierBill::create([
            'number' => 'BILL-2026-0001', 'supplier_id' => $supplier->id,
            'date' => '2026-12-05', 'subtotal' => 0, 'vat_amount' => 0, 'total' => 0,
            'status' => 'draft',
        ]);

        $this->expectException(InvalidArgumentException::class);
        $service->receiveBill($emptyBill);
    }

    public function test_payment_updates_status_and_overpayment_throws(): void
    {
        $this->requiresIntegration();
        $this->seedAccounts();

        $supplier = Supplier::create(['name' => 'شركة التقنية الحديثة', 'city' => 'الدمام']);
        $service = app(PurchaseService::class);

        $bill = SupplierBill::create([
            'number' => 'BILL-2026-0001', 'supplier_id' => $supplier->id,
            'date' => '2026-12-05', 'subtotal' => 1000.00, 'vat_amount' => 150.00,
            'total' => 1150.00, 'status' => 'issued',
        ]);
        BillLine::create([
            'supplier_bill_id' => $bill->id, 'description' => 'بند تجريبي',
            'quantity' => 1, 'unit_price' => 1000.00, 'vat_rate' => 15, 'line_total' => 1000.00,
        ]);

        $payment = $service->recordPayment($bill, 500.00, 'bank', 'TRF-1');

        $this->assertEquals(500.00, (float) $payment->amount);
        $this->assertEquals('partially_paid', $bill->fresh()->status);
        $this->assertEquals(650.00, $bill->fresh()->remaining());

        $this->expectException(InvalidArgumentException::class);
        $service->recordPayment($bill->fresh(), 651.00, 'bank');
    }

    public function test_payment_of_zero_or_negative_amount_throws(): void
    {
        $this->requiresIntegration();
        $this->seedAccounts();

        $supplier = Supplier::create(['name' => 'شركة التقنية الحديثة', 'city' => 'الدمام']);
        $service = app(PurchaseService::class);

        $bill = SupplierBill::create([
            'number' => 'BILL-2026-0001', 'supplier_id' => $supplier->id,
            'date' => '2026-12-05', 'subtotal' => 1000.00, 'vat_amount' => 150.00,
            'total' => 1150.00, 'status' => 'issued',
        ]);

        $this->expectException(InvalidArgumentException::class);
        $service->recordPayment($bill, 0, 'cash');
    }

    public function test_purchases_pages_return_200(): void
    {
        $supplier = Supplier::create(['name' => 'شركة الخليج للتوريدات', 'city' => 'الرياض']);
        $order = PurchaseOrder::create([
            'number' => 'PO-2026-0001', 'supplier_id' => $supplier->id,
            'date' => '2026-12-05', 'subtotal' => 1000.00, 'vat_amount' => 150.00,
            'total' => 1150.00, 'status' => 'draft',
        ]);
        $order->lines()->create(['description' => 'بند تجريبي', 'quantity' => 1, 'unit_price' => 1000.00]);
        $bill = SupplierBill::create([
            'number' => 'BILL-2026-0001', 'supplier_id' => $supplier->id,
            'purchase_order_id' => $order->id, 'date' => '2026-12-05',
            'subtotal' => 1000.00, 'vat_amount' => 150.00, 'total' => 1150.00, 'status' => 'draft',
        ]);
        $bill->lines()->create(['description' => 'بند تجريبي', 'quantity' => 1, 'unit_price' => 1000.00, 'vat_rate' => 15, 'line_total' => 1000.00]);

        $this->get(route('purchases.suppliers'))->assertOk();
        $this->get(route('purchases.suppliers.create'))->assertOk();
        $this->get(route('purchases.orders'))->assertOk();
        $this->get(route('purchases.orders.create'))->assertOk();
        $this->get(route('purchases.orders.show', $order->id))->assertOk();
        $this->get(route('purchases.bills'))->assertOk();
        $this->get(route('purchases.bills.show', $bill->id))->assertOk();
        $this->get(route('purchases.bills.payments.create', $bill->id))->assertOk();

        // POST flows that need no other module: create supplier + PO, convert PO to bill
        $this->post(route('purchases.suppliers.store'), ['name' => 'مورد اختبار', 'city' => 'مكة'])
            ->assertRedirect(route('purchases.suppliers'));
        $this->assertDatabaseHas('suppliers', ['name' => 'مورد اختبار']);

        $this->post(route('purchases.orders.store'), [
            'supplier_id' => $supplier->id,
            'date' => '2026-12-05',
            'description' => ['بند واحد'],
            'quantity' => [2],
            'unit_price' => [250.00],
        ])->assertRedirect();
        $this->assertDatabaseHas('purchase_orders', ['total' => 575.00]);

        $this->post(route('purchases.orders.to-bill', $order->id))
            ->assertRedirect(route('purchases.bills.show', SupplierBill::latest('id')->first()->id));
        $this->assertEquals('received', $order->fresh()->status);
    }
}
