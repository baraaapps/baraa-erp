<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\JournalEntry;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\SupplierBill;
use App\Models\User;
use App\Services\InvoiceService;
use App\Services\PurchaseService;
use App\Services\ReturnService;
use App\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\TestCase;

class ReturnsFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\AccountingSeeder::class);
        $this->seed(\Database\Seeders\InventorySeeder::class);
    }

    /** فاتورة مصدرة (لابتوبان) لعميل، مدفوعة بالكامل. */
    protected function issuedPaidInvoice(int $quantity = 2): Invoice
    {
        $customer = Customer::create(['name' => 'شركة النور للتجارة', 'city' => 'الرياض']);
        $product = Product::where('name', 'لابتوب HP 250')->firstOrFail();

        $service = app(InvoiceService::class);
        $invoice = Invoice::create([
            'number' => $service->nextNumber(),
            'customer_id' => $customer->id,
            'date' => '2026-12-05',
            'due_date' => '2027-01-04',
            'subtotal' => $quantity * 2999,
            'vat_amount' => round($quantity * 2999 * 0.15, 2),
            'total' => round($quantity * 2999 * 1.15, 2),
            'paid_amount' => 0,
            'status' => 'draft',
        ]);
        $invoice->lines()->create([
            'product_id' => $product->id,
            'description' => 'لابتوب HP 250',
            'quantity' => $quantity,
            'unit_price' => 2999,
            'vat_rate' => 15,
            'line_total' => $quantity * 2999,
        ]);

        $service->issue($invoice->fresh());
        $service->recordPayment($invoice->fresh(), (float) $invoice->total, 'bank');

        return $invoice->fresh();
    }

    /** فاتورة مورد مستلمة (5 لابتوبات) دون سداد. */
    protected function receivedBill(int $quantity = 5): SupplierBill
    {
        $supplier = Supplier::create(['name' => 'شركة الخليج للتوريدات', 'city' => 'الرياض']);
        $product = Product::where('name', 'لابتوب HP 250')->firstOrFail();

        $service = app(PurchaseService::class);
        $bill = SupplierBill::create([
            'number' => $service->nextBillNumber(),
            'supplier_id' => $supplier->id,
            'date' => '2026-12-05',
            'subtotal' => $quantity * 2200,
            'vat_amount' => round($quantity * 2200 * 0.15, 2),
            'total' => round($quantity * 2200 * 1.15, 2),
            'paid_amount' => 0,
            'status' => 'draft',
        ]);
        $bill->lines()->create([
            'product_id' => $product->id,
            'description' => 'لابتوب HP 250',
            'quantity' => $quantity,
            'unit_price' => 2200,
            'vat_rate' => 15,
            'line_total' => $quantity * 2200,
        ]);

        $service->receiveBill($bill->fresh());

        return $bill->fresh();
    }

    public function test_sales_return_restores_stock_posts_balanced_journal_and_reduces_customer_balance(): void
    {
        $invoice = $this->issuedPaidInvoice(2);
        $product = Product::where('name', 'لابتوب HP 250')->firstOrFail();
        $stock = app(StockService::class);

        $this->assertSame(18, $stock->currentStock($product->id, 1));
        $this->assertSame(0.0, $invoice->customer->fresh()->balance());

        $return = app(ReturnService::class)->createSalesReturn($invoice->fresh(), [
            ['invoice_line_id' => $invoice->lines->first()->id, 'quantity' => 1],
        ], '2026-12-05', 'بضاعة تالفة');

        // إعادة المخزون
        $this->assertSame(19, $stock->currentStock($product->id, 1));
        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $product->id, 'type' => 'in',
            'reference_type' => 'sales_return', 'reference_id' => $return->id,
        ]);

        // قيد عكسي متوازن (مبيعات + عكس تكلفة)
        $entries = JournalEntry::where('reference_type', 'sales_return')
            ->where('reference_id', $return->id)->get();
        $this->assertCount(2, $entries);
        foreach ($entries as $entry) {
            $this->assertSame($entry->totalDebit(), $entry->totalCredit());
            $this->assertGreaterThan(0, $entry->totalDebit());
        }
        // قيد المبيعات العكسي: مدين 4010 + 2020 = 3448.85
        $salesEntry = $entries->first(fn (JournalEntry $e) => str_starts_with($e->description, 'مرتجع مبيعات'));
        $this->assertSame(3448.85, $salesEntry->totalDebit());

        // تخفيض المتبقي ورصيد العميل
        $invoice = $invoice->fresh();
        $this->assertSame(3448.85, (float) $invoice->returned_amount);
        $this->assertSame(-3448.85, $invoice->remaining());
        $this->assertSame(-3448.85, $invoice->customer->fresh()->balance());
        $this->assertSame('partial', $invoice->returnStatus());
    }

    public function test_purchase_return_removes_stock_posts_reversing_journal_and_reduces_supplier_balance(): void
    {
        $bill = $this->receivedBill(5);
        $product = Product::where('name', 'لابتوب HP 250')->firstOrFail();
        $stock = app(StockService::class);

        $this->assertSame(25, $stock->currentStock($product->id, 1));
        $this->assertSame(12650.0, $bill->supplier->fresh()->balance());

        $return = app(ReturnService::class)->createPurchaseReturn($bill->fresh(), [
            ['bill_line_id' => $bill->lines->first()->id, 'quantity' => 2],
        ], '2026-12-05', 'بضاعة معيبة');

        $this->assertSame(23, $stock->currentStock($product->id, 1));
        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $product->id, 'type' => 'out',
            'reference_type' => 'purchase_return', 'reference_id' => $return->id,
        ]);

        $entry = JournalEntry::where('reference_type', 'purchase_return')
            ->where('reference_id', $return->id)->firstOrFail();
        $this->assertSame($entry->totalDebit(), $entry->totalCredit());
        $this->assertSame(5060.0, $entry->totalDebit()); // 2 × (2200 + 330 ضريبة)

        $bill = $bill->fresh();
        $this->assertSame(5060.0, (float) $bill->returned_amount);
        $this->assertSame(7590.0, $bill->remaining());
        $this->assertSame(7590.0, $bill->supplier->fresh()->balance());
        $this->assertSame('partial', $bill->returnStatus());
    }

    public function test_over_return_is_rejected(): void
    {
        $invoice = $this->issuedPaidInvoice(2);
        $service = app(ReturnService::class);
        $lineId = $invoice->lines->first()->id;

        // إرجاع أكثر من المُفوتر دفعة واحدة
        $this->expectException(InvalidArgumentException::class);
        $service->createSalesReturn($invoice->fresh(), [
            ['invoice_line_id' => $lineId, 'quantity' => 3],
        ]);
    }

    public function test_second_return_beyond_remaining_is_rejected(): void
    {
        $invoice = $this->issuedPaidInvoice(2);
        $service = app(ReturnService::class);
        $lineId = $invoice->lines->first()->id;

        $service->createSalesReturn($invoice->fresh(), [
            ['invoice_line_id' => $lineId, 'quantity' => 2],
        ]);

        // الفاتورة مُرتجعة بالكامل؛ أي إرجاع إضافي مرفوض
        $this->expectException(InvalidArgumentException::class);
        $service->createSalesReturn($invoice->fresh(), [
            ['invoice_line_id' => $lineId, 'quantity' => 1],
        ]);
    }

    public function test_purchase_over_return_is_rejected(): void
    {
        $bill = $this->receivedBill(5);
        $service = app(ReturnService::class);

        $this->expectException(InvalidArgumentException::class);
        $service->createPurchaseReturn($bill->fresh(), [
            ['bill_line_id' => $bill->lines->first()->id, 'quantity' => 6],
        ]);
    }

    public function test_credit_note_totals_include_vat(): void
    {
        $invoice = $this->issuedPaidInvoice(2);

        $return = app(ReturnService::class)->createSalesReturn($invoice->fresh(), [
            ['invoice_line_id' => $invoice->lines->first()->id, 'quantity' => 2],
        ]);

        $this->assertSame('SR-2026-0001', $return->number);
        $this->assertSame(5998.0, (float) $return->subtotal);
        $this->assertSame(899.70, (float) $return->vat_amount);
        $this->assertSame(6897.70, (float) $return->total);
        $this->assertCount(1, $return->lines);
        $this->assertSame('full', $invoice->fresh()->returnStatus());
    }

    public function test_debit_note_number_and_totals(): void
    {
        $bill = $this->receivedBill(5);

        $return = app(ReturnService::class)->createPurchaseReturn($bill->fresh(), [
            ['bill_line_id' => $bill->lines->first()->id, 'quantity' => 1],
        ]);

        $this->assertSame('PR-2026-0001', $return->number);
        $this->assertSame(2200.0, (float) $return->subtotal);
        $this->assertSame(330.0, (float) $return->vat_amount);
        $this->assertSame(2530.0, (float) $return->total);
    }

    public function test_return_pages_return_200(): void
    {
        $invoice = $this->issuedPaidInvoice(2);
        $return = app(ReturnService::class)->createSalesReturn($invoice->fresh(), [
            ['invoice_line_id' => $invoice->lines->first()->id, 'quantity' => 1],
        ]);

        $this->get(route('sales.returns'))->assertOk()->assertSee($return->number);
        $this->get(route('sales.returns.create', ['invoice_id' => $invoice->id]))
            ->assertOk()->assertSee('لابتوب HP 250');
        $this->get(route('sales.returns.show', $return))
            ->assertOk()->assertSee('إشعار دائن')->assertSee('3,448.85');

        $bill = $this->receivedBill(5);
        $purchaseReturn = app(ReturnService::class)->createPurchaseReturn($bill->fresh(), [
            ['bill_line_id' => $bill->lines->first()->id, 'quantity' => 1],
        ]);

        $this->get(route('purchases.returns'))->assertOk()->assertSee($purchaseReturn->number);
        $this->get(route('purchases.returns.create', ['supplier_bill_id' => $bill->id]))
            ->assertOk()->assertSee('لابتوب HP 250');
        $this->get(route('purchases.returns.show', $purchaseReturn))
            ->assertOk()->assertSee('إشعار مدين')->assertSee('2,530.00');
    }

    public function test_invoice_show_displays_return_status(): void
    {
        $invoice = $this->issuedPaidInvoice(2);
        app(ReturnService::class)->createSalesReturn($invoice->fresh(), [
            ['invoice_line_id' => $invoice->lines->first()->id, 'quantity' => 1],
        ]);

        $this->get(route('sales.invoices.show', $invoice))
            ->assertOk()
            ->assertSee('مرتجعة جزئياً')
            ->assertSee('SR-2026-0001');
    }

    public function test_warehouse_user_cannot_create_sales_return(): void
    {
        $invoice = $this->issuedPaidInvoice(2);
        $warehouse = User::where('email', 'warehouse@baraaapps.com')->firstOrFail();
        $this->actingAs($warehouse);

        $this->get(route('sales.returns'))->assertForbidden();
        $this->post(route('sales.returns.store'), [
            'invoice_id' => $invoice->id,
            'date' => '2026-12-05',
            'lines' => [['invoice_line_id' => $invoice->lines->first()->id, 'quantity' => 1]],
        ])->assertForbidden();

        $this->assertDatabaseCount('sales_returns', 0);
    }

    public function test_sales_user_can_create_return_via_post(): void
    {
        $invoice = $this->issuedPaidInvoice(2);
        $sales = User::where('email', 'sales@baraaapps.com')->firstOrFail();
        $this->actingAs($sales);

        $response = $this->post(route('sales.returns.store'), [
            'invoice_id' => $invoice->id,
            'date' => '2026-12-05',
            'notes' => 'إرجاع من الواجهة',
            'lines' => [['invoice_line_id' => $invoice->lines->first()->id, 'quantity' => 1]],
        ]);

        $response->assertRedirect();
        $this->assertDatabaseCount('sales_returns', 1);
    }

    public function test_draft_invoice_cannot_be_returned(): void
    {
        $customer = Customer::create(['name' => 'شركة النور للتجارة', 'city' => 'الرياض']);
        $service = app(InvoiceService::class);
        $invoice = Invoice::create([
            'number' => $service->nextNumber(),
            'customer_id' => $customer->id,
            'date' => '2026-12-05',
            'subtotal' => 2999,
            'vat_amount' => 449.85,
            'total' => 3448.85,
            'paid_amount' => 0,
            'status' => 'draft',
        ]);
        $invoice->lines()->create([
            'description' => 'لابتوب HP 250',
            'quantity' => 1,
            'unit_price' => 2999,
            'vat_rate' => 15,
            'line_total' => 2999,
        ]);

        $this->expectException(InvalidArgumentException::class);
        app(ReturnService::class)->createSalesReturn($invoice->fresh(), [
            ['invoice_line_id' => $invoice->lines->first()->id, 'quantity' => 1],
        ]);
    }
}
