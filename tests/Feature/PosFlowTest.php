<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\JournalEntry;
use App\Models\Product;
use App\Models\User;
use App\Services\PosService;
use App\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PosFlowTest extends TestCase
{
    use RefreshDatabase;

    protected Product $mouse;
    protected Product $keyboard;
    protected Customer $walkIn;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\AccountingSeeder::class);
        $this->seed(\Database\Seeders\InventorySeeder::class);
        $this->seed(\Database\Seeders\PosSeeder::class);

        $this->mouse = Product::where('sku', 'PRD-007')->firstOrFail(); // ماوس لاسلكي 79 ر.س، مخزون 50
        $this->keyboard = Product::where('sku', 'PRD-008')->firstOrFail(); // لوحة مفاتيح 129 ر.س، مخزون 40
        $this->walkIn = Customer::where('name', PosService::WALK_IN_NAME)->firstOrFail();
    }

    protected function stock(int $productId): int
    {
        return app(StockService::class)->currentStock($productId, 1);
    }

    /** كل قيد مرتبط بالفاتورة يجب أن يكون متوازنًا (مدين = دائن). */
    protected function assertInvoiceJournalsBalanced(Invoice $invoice): void
    {
        $entries = JournalEntry::whereIn('reference_type', ['invoice', 'invoice_payment'])
            ->where('reference_id', $invoice->id)
            ->with('lines')
            ->get();

        $this->assertNotEmpty($entries, 'لا توجد قيود مرتبطة بالفاتورة.');
        foreach ($entries as $entry) {
            $debit = round($entry->lines->sum('debit'), 2);
            $credit = round($entry->lines->sum('credit'), 2);
            $this->assertSame($credit, $debit, 'القيد '.$entry->number.' غير متوازن.');
        }
    }

    /* ================= الصفحة والبحث ================= */

    public function test_pos_page_returns_200_with_products_and_summary(): void
    {
        $this->get(route('pos.index'))
            ->assertOk()
            ->assertSee('نقاط البيع')
            ->assertSee('ماوس لاسلكي')
            ->assertSee('لوحة مفاتيح')
            ->assertSee('مبيعات اليوم')
            ->assertSee('نقدي')
            ->assertSee('بطاقة');
    }

    public function test_search_by_barcode_and_name(): void
    {
        $byBarcode = $this->getJson(route('pos.search', ['q' => '622000100007']))->assertOk();
        $byBarcode->assertJsonCount(1)->assertJsonFragment(['name' => 'ماوس لاسلكي', 'stock' => 50]);

        $byName = $this->getJson(route('pos.search', ['q' => 'لوحة']))->assertOk();
        $byName->assertJsonFragment(['name' => 'لوحة مفاتيح']);
    }

    /* ================= إتمام البيع ================= */

    public function test_cash_sale_creates_paid_invoice_decrements_stock_and_posts_balanced_journals_with_qr(): void
    {
        // ماوس ×2: صافي 158.00 + ضريبة 23.70 = 181.70؛ المستلم 200 → الباقي 18.30
        $response = $this->post(route('pos.complete'), [
            'method' => 'cash',
            'tendered' => 200,
            'lines' => [['product_id' => $this->mouse->id, 'quantity' => 2]],
        ]);

        $invoice = Invoice::where('source', 'pos')->firstOrFail();
        $response->assertRedirect(route('pos.receipt', $invoice));

        $this->assertSame('paid', $invoice->status);
        $this->assertSame('pos', $invoice->source);
        $this->assertEqualsWithDelta(158.00, (float) $invoice->subtotal, 0.001);
        $this->assertEqualsWithDelta(23.70, (float) $invoice->vat_amount, 0.001);
        $this->assertEqualsWithDelta(181.70, (float) $invoice->total, 0.001);
        $this->assertEqualsWithDelta(181.70, (float) $invoice->paid_amount, 0.001);
        $this->assertSame($this->walkIn->id, $invoice->customer_id);
        $this->assertNotEmpty($invoice->zatca_qr, 'الفاتورة بلا رمز ZATCA.');

        // المخزون نقص
        $this->assertSame(48, $this->stock($this->mouse->id));

        // الدفعة: نقدي، المستلم والباقي محفوظان
        $payment = $invoice->payments()->firstOrFail();
        $this->assertSame('cash', $payment->method);
        $this->assertEqualsWithDelta(181.70, (float) $payment->amount, 0.001);
        $this->assertEqualsWithDelta(200.00, (float) $payment->tendered_amount, 0.001);
        $this->assertEqualsWithDelta(18.30, (float) $payment->change_amount, 0.001);

        // القيود متوازنة: قيد مبيعات (1030/4010/2020) + قيد تكلفة + قيد دفعة (1010)
        $this->assertInvoiceJournalsBalanced($invoice);
        $this->assertDatabaseHas('journal_lines', ['account_id' => \App\Models\Account::where('code', '1010')->first()->id, 'debit' => 181.70]);
    }

    public function test_card_sale_records_mada_payment_to_bank_account(): void
    {
        $this->post(route('pos.complete'), [
            'method' => 'card',
            'lines' => [['product_id' => $this->keyboard->id, 'quantity' => 1]],
        ]);

        $invoice = Invoice::where('source', 'pos')->firstOrFail();
        $this->assertSame('paid', $invoice->status);
        $this->assertEqualsWithDelta(148.35, (float) $invoice->total, 0.001); // 129 + 19.35

        $payment = $invoice->payments()->firstOrFail();
        $this->assertSame('mada', $payment->method);
        $this->assertEqualsWithDelta(148.35, (float) $payment->tendered_amount, 0.001);
        $this->assertEqualsWithDelta(0.0, (float) $payment->change_amount, 0.001);

        // دفعة البطاقة (مدى) تُرحَّل للبنك 1020 لا للصندوق
        $this->assertDatabaseHas('journal_lines', [
            'account_id' => \App\Models\Account::where('code', '1020')->first()->id,
            'debit' => 148.35,
        ]);
        $this->assertInvoiceJournalsBalanced($invoice);
    }

    public function test_sale_with_named_customer_uses_that_customer(): void
    {
        $customer = Customer::create(['name' => 'شركة النور للتجارة', 'city' => 'الرياض']);

        $this->post(route('pos.complete'), [
            'customer_id' => $customer->id,
            'method' => 'cash',
            'tendered' => 100,
            'lines' => [['product_id' => $this->mouse->id, 'quantity' => 1]],
        ]);

        $invoice = Invoice::where('source', 'pos')->firstOrFail();
        $this->assertSame($customer->id, $invoice->customer_id);
        $this->assertEqualsWithDelta(90.85, (float) $invoice->total, 0.001); // 79 + 11.85
    }

    /* ================= الحماية ================= */

    public function test_over_stock_sale_is_blocked_and_writes_nothing(): void
    {
        $response = $this->post(route('pos.complete'), [
            'method' => 'cash',
            'tendered' => 100000,
            'lines' => [['product_id' => $this->mouse->id, 'quantity' => 51]], // المتاح 50
        ]);

        $response->assertSessionHasErrors();
        $this->assertSame(0, Invoice::where('source', 'pos')->count());
        $this->assertSame(50, $this->stock($this->mouse->id));
        $this->assertSame(0, JournalEntry::where('reference_type', 'invoice')->count());
    }

    public function test_insufficient_cash_tendered_is_blocked(): void
    {
        $response = $this->post(route('pos.complete'), [
            'method' => 'cash',
            'tendered' => 50, // الإجمالي 90.85
            'lines' => [['product_id' => $this->mouse->id, 'quantity' => 1]],
        ]);

        $response->assertSessionHasErrors();
        $this->assertSame(0, Invoice::where('source', 'pos')->count());
        $this->assertSame(50, $this->stock($this->mouse->id));
    }

    /* ================= الملخص اليومي والإيصال والقائمة ================= */

    public function test_daily_summary_splits_cash_and_card(): void
    {
        // بيع نقدي: ماوس ×1 = 90.85
        $this->post(route('pos.complete'), [
            'method' => 'cash', 'tendered' => 100,
            'lines' => [['product_id' => $this->mouse->id, 'quantity' => 1]],
        ]);
        // بيع بطاقة: لوحة ×1 = 148.35
        $this->post(route('pos.complete'), [
            'method' => 'card',
            'lines' => [['product_id' => $this->keyboard->id, 'quantity' => 1]],
        ]);

        $summary = app(PosService::class)->dailySummary();
        $this->assertSame(2, $summary['count']);
        $this->assertEqualsWithDelta(239.20, $summary['total'], 0.001);
        $this->assertEqualsWithDelta(90.85, $summary['cash_total'], 0.001);
        $this->assertEqualsWithDelta(148.35, $summary['card_total'], 0.001);
        $this->assertSame(1, $summary['cash_count']);
        $this->assertSame(1, $summary['card_count']);

        // الملخص يظهر على الصفحة أيضًا
        $this->get(route('pos.index'))->assertOk()->assertSee('239.20');
    }

    public function test_receipt_page_shows_invoice_qr_and_change(): void
    {
        $this->post(route('pos.complete'), [
            'method' => 'cash', 'tendered' => 200,
            'lines' => [['product_id' => $this->mouse->id, 'quantity' => 2]],
        ]);
        $invoice = Invoice::where('source', 'pos')->firstOrFail();

        $this->get(route('pos.receipt', $invoice))
            ->assertOk()
            ->assertSee($invoice->number)
            ->assertSee('فاتورة مبسطة')
            ->assertSee('18.30') // الباقي
            ->assertSee('الفاتورة الإلكترونية');
    }

    public function test_receipt_redirects_for_regular_invoice(): void
    {
        $regular = Invoice::create([
            'number' => 'INV-2026-9999',
            'customer_id' => $this->walkIn->id,
            'date' => now()->format('Y-m-d'),
            'subtotal' => 100, 'vat_amount' => 15, 'total' => 115,
            'status' => 'draft', 'source' => 'regular',
        ]);

        $this->get(route('pos.receipt', $regular))
            ->assertRedirect(route('sales.invoices.show', $regular));
    }

    public function test_sales_list_filters_pos_invoices(): void
    {
        $this->post(route('pos.complete'), [
            'method' => 'cash', 'tendered' => 100,
            'lines' => [['product_id' => $this->mouse->id, 'quantity' => 1]],
        ]);
        $pos = Invoice::where('source', 'pos')->firstOrFail();

        $regular = Invoice::create([
            'number' => 'INV-2026-9998',
            'customer_id' => $this->walkIn->id,
            'date' => now()->format('Y-m-d'),
            'subtotal' => 100, 'vat_amount' => 15, 'total' => 115,
            'status' => 'draft', 'source' => 'regular',
        ]);

        $this->get(route('sales.invoices', ['source' => 'pos']))
            ->assertOk()
            ->assertSee($pos->number)
            ->assertDontSee($regular->number)
            ->assertSee('نقاط بيع');
    }

    /* ================= الصلاحيات ================= */

    public function test_warehouse_user_cannot_open_pos_or_complete_sale(): void
    {
        $warehouse = User::where('email', 'warehouse@baraaapps.com')->firstOrFail();
        $this->actingAs($warehouse);

        $this->get(route('pos.index'))->assertForbidden();
        $this->post(route('pos.complete'), [
            'method' => 'cash', 'tendered' => 100,
            'lines' => [['product_id' => $this->mouse->id, 'quantity' => 1]],
        ])->assertForbidden();

        $this->assertSame(0, Invoice::where('source', 'pos')->count());
        $this->assertSame(50, $this->stock($this->mouse->id));
    }

    public function test_sales_user_can_open_pos_and_complete_sale(): void
    {
        $sales = User::where('email', 'sales@baraaapps.com')->firstOrFail();
        $this->actingAs($sales);

        $this->get(route('pos.index'))->assertOk();
        $this->post(route('pos.complete'), [
            'method' => 'cash', 'tendered' => 100,
            'lines' => [['product_id' => $this->mouse->id, 'quantity' => 1]],
        ])->assertRedirect();

        $this->assertSame(1, Invoice::where('source', 'pos')->count());
    }
}
