<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Quotation;
use App\Services\InvoiceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\TestCase;

class SalesFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->customer = Customer::create([
            'name' => 'شركة النور للتجارة',
            'city' => 'الرياض',
            'phone' => '0112345678',
        ]);
    }

    protected Customer $customer;

    /** اختبارات التكامل مع المحاسبة/المخزون/ZATCA تحتاج تلك الوحدات. */
    protected function integrationReady(): bool
    {
        return class_exists(\App\Services\JournalService::class)
            && class_exists(\App\Services\StockService::class)
            && class_exists(\App\Services\ZatcaService::class)
            && class_exists(\App\Models\Account::class)
            && class_exists(\App\Models\Product::class)
            && class_exists(\Database\Seeders\AccountingSeeder::class)
            && class_exists(\Database\Seeders\InventorySeeder::class);
    }

    protected function seedDependencies(): void
    {
        $this->seed(\Database\Seeders\AccountingSeeder::class);
        $this->seed(\Database\Seeders\InventorySeeder::class);
    }

    /* ================= تدفقات تعمل بوحدة المبيعات وحدها ================= */

    public function test_customers_page_returns_200(): void
    {
        $this->get(route('sales.customers'))->assertOk()->assertSee('شركة النور للتجارة');
    }

    public function test_create_customer_via_post(): void
    {
        $this->post(route('sales.customers.store'), [
            'name' => 'مؤسسة الأفق',
            'city' => 'جدة',
            'phone' => '0123456789',
        ])->assertRedirect(route('sales.customers'));

        $this->assertDatabaseHas('customers', ['name' => 'مؤسسة الأفق', 'city' => 'جدة']);
    }

    public function test_create_quotation_and_accept(): void
    {
        $response = $this->post(route('sales.quotations.store'), [
            'customer_id' => $this->customer->id,
            'date' => '2026-12-05',
            'valid_until' => '2027-01-04',
            'lines' => [
                ['description' => 'لابتوب HP 250', 'quantity' => 2, 'unit_price' => 2999],
                ['description' => 'ماوس لاسلكي', 'quantity' => 5, 'unit_price' => 79],
            ],
        ]);

        $quotation = Quotation::first();
        $this->assertNotNull($quotation);
        $response->assertRedirect(route('sales.quotations.show', $quotation));

        // الصافي 5998 + 395 = 6393، الضريبة 958.95، الإجمالي 7351.95
        $this->assertEquals(6393.00, (float) $quotation->subtotal);
        $this->assertEquals(958.95, (float) $quotation->vat_amount);
        $this->assertEquals(7351.95, (float) $quotation->total);
        $this->assertEquals(2, $quotation->lines()->count());
        $this->assertStringStartsWith('QT-'.now()->format('Y').'-', $quotation->number);

        $this->post(route('sales.quotations.accept', $quotation))->assertRedirect();
        $this->assertEquals('accepted', $quotation->fresh()->status);
    }

    public function test_create_invoice_with_two_lines_totals_correct(): void
    {
        $response = $this->post(route('sales.invoices.store'), [
            'customer_id' => $this->customer->id,
            'date' => '2026-12-05',
            'due_date' => '2027-01-04',
            'lines' => [
                ['description' => 'لابتوب HP 250', 'quantity' => 1, 'unit_price' => 2999],
                ['description' => 'ماوس لاسلكي', 'quantity' => 2, 'unit_price' => 79],
            ],
        ]);

        $invoice = Invoice::first();
        $this->assertNotNull($invoice);
        $response->assertRedirect(route('sales.invoices.show', $invoice));

        // الصافي 2999 + 158 = 3157، الضريبة 473.55، الإجمالي 3630.55
        $this->assertEquals('draft', $invoice->status);
        $this->assertEquals(3157.00, (float) $invoice->subtotal);
        $this->assertEquals(473.55, (float) $invoice->vat_amount);
        $this->assertEquals(3630.55, (float) $invoice->total);
        $this->assertEquals(0.0, (float) $invoice->paid_amount);
        $this->assertEquals(3630.55, $invoice->remaining());
        $this->assertEquals(2, $invoice->lines()->count());
        $this->assertStringStartsWith('INV-'.now()->format('Y').'-', $invoice->number);

        $this->get(route('sales.invoices.show', $invoice))->assertOk()->assertSee($invoice->number);
        $this->get(route('sales.invoices'))->assertOk()->assertSee($invoice->number);
    }

    public function test_create_invoice_from_quotation_copies_lines_and_totals(): void
    {
        $quotation = Quotation::create([
            'number' => 'QT-'.now()->format('Y').'-0001',
            'customer_id' => $this->customer->id,
            'date' => '2026-12-05',
            'subtotal' => 6393.00,
            'vat_amount' => 958.95,
            'total' => 7351.95,
            'status' => 'accepted',
        ]);
        $quotation->lines()->create(['description' => 'لابتوب HP 250', 'quantity' => 2, 'unit_price' => 2999, 'vat_rate' => 15]);
        $quotation->lines()->create(['description' => 'ماوس لاسلكي', 'quantity' => 5, 'unit_price' => 79, 'vat_rate' => 15]);

        $invoice = app(InvoiceService::class)->createFromQuotation($quotation);

        $this->assertEquals('draft', $invoice->status);
        $this->assertEquals($quotation->id, $invoice->quotation_id);
        $this->assertEquals(7351.95, (float) $invoice->total);
        $this->assertEquals(2, $invoice->lines()->count());
        $this->assertEquals(5998.00, (float) $invoice->lines()->first()->line_total);
    }

    public function test_customer_balance_is_issued_total_minus_paid(): void
    {
        Invoice::create([
            'number' => 'INV-'.now()->format('Y').'-0001',
            'customer_id' => $this->customer->id,
            'date' => '2026-12-05',
            'subtotal' => 1000, 'vat_amount' => 150, 'total' => 1150,
            'paid_amount' => 150, 'status' => 'partially_paid',
        ]);
        // مسودة لا تدخل في الرصيد
        Invoice::create([
            'number' => 'INV-'.now()->format('Y').'-0002',
            'customer_id' => $this->customer->id,
            'date' => '2026-12-05',
            'subtotal' => 500, 'vat_amount' => 75, 'total' => 575,
            'paid_amount' => 0, 'status' => 'draft',
        ]);

        $this->assertEquals(1000.00, $this->customer->fresh()->balance());
    }

    /* ================= تكامل: الإصدار والدفع (يحتاج الوحدات الأخرى) ================= */

    public function test_issue_posts_balanced_journal_decrements_stock_and_sets_zatca_qr(): void
    {
        if (! $this->integrationReady()) {
            $this->markTestSkipped('تكامل معلّق: خدمات JournalService / StockService / ZatcaService ووحدتا المحاسبة والمخزون لم تُدمجا بعد.');
        }

        $this->seedDependencies();

        $laptop = \App\Models\Product::where('name', 'لابتوب HP 250')->firstOrFail();
        $mouse = \App\Models\Product::where('name', 'ماوس لاسلكي')->firstOrFail();
        $stock = app(\App\Services\StockService::class);
        $this->assertEquals(20, $stock->currentStock($laptop->id, 1));
        $this->assertEquals(50, $stock->currentStock($mouse->id, 1));

        $invoice = Invoice::create([
            'number' => 'INV-'.now()->format('Y').'-0001',
            'customer_id' => $this->customer->id,
            'date' => '2026-12-05',
            'subtotal' => 3157.00, 'vat_amount' => 473.55, 'total' => 3630.55,
            'paid_amount' => 0, 'status' => 'draft',
        ]);
        $invoice->lines()->create(['product_id' => $laptop->id, 'description' => 'لابتوب HP 250', 'quantity' => 1, 'unit_price' => 2999, 'vat_rate' => 15, 'line_total' => 2999]);
        $invoice->lines()->create(['product_id' => $mouse->id, 'description' => 'ماوس لاسلكي', 'quantity' => 2, 'unit_price' => 79, 'vat_rate' => 15, 'line_total' => 158]);

        $this->post(route('sales.invoices.issue', $invoice))->assertRedirect();

        $invoice = $invoice->fresh();
        $this->assertEquals('issued', $invoice->status);
        $this->assertNotEmpty($invoice->zatca_qr);
        // TLV بصيغة base64 صالحة
        $this->assertNotFalse(base64_decode($invoice->zatca_qr, true));

        // القيد متوازن: مدين 1030 بالإجمالي = دائن 4010 + 2020
        $entry = \App\Models\JournalEntry::where('reference_type', 'invoice')
            ->where('reference_id', $invoice->id)->firstOrFail();
        $this->assertEquals($entry->totalDebit(), $entry->totalCredit());
        $this->assertEquals(3630.55, $entry->totalDebit());

        // المخزون خُصم من المستودع 1
        $this->assertEquals(19, $stock->currentStock($laptop->id, 1));
        $this->assertEquals(48, $stock->currentStock($mouse->id, 1));

        // صفحة عرض الفاتورة تُظهر كتلة ZATCA
        $this->get(route('sales.invoices.show', $invoice))
            ->assertOk()
            ->assertSee('ZATCA')
            ->assertSee($invoice->number);

        // إصدار ثانٍ يرمي استثناءً
        $this->expectException(InvalidArgumentException::class);
        app(InvoiceService::class)->issue($invoice->fresh());
    }

    public function test_payment_updates_status_and_overpayment_throws(): void
    {
        if (! $this->integrationReady()) {
            $this->markTestSkipped('تكامل معلّق: خدمات JournalService / StockService / ZatcaService ووحدتا المحاسبة والمخزون لم تُدمجا بعد.');
        }

        $this->seedDependencies();

        $mouse = \App\Models\Product::where('name', 'ماوس لاسلكي')->firstOrFail();
        $service = app(InvoiceService::class);

        $invoice = Invoice::create([
            'number' => 'INV-'.now()->format('Y').'-0001',
            'customer_id' => $this->customer->id,
            'date' => '2026-12-05',
            'subtotal' => 1000.00, 'vat_amount' => 150.00, 'total' => 1150.00,
            'paid_amount' => 0, 'status' => 'draft',
        ]);
        $invoice->lines()->create(['product_id' => $mouse->id, 'description' => 'ماوس لاسلكي', 'quantity' => 1, 'unit_price' => 1000, 'vat_rate' => 15, 'line_total' => 1000]);
        $service->issue($invoice);
        $invoice = $invoice->fresh();

        // دفعة جزئية عبر الواجهة
        $this->post(route('sales.invoices.payments.store', $invoice), [
            'amount' => 500, 'method' => 'cash', 'reference' => 'إيصال 1',
        ])->assertRedirect(route('sales.invoices.show', $invoice));
        $invoice = $invoice->fresh();
        $this->assertEquals('partially_paid', $invoice->status);
        $this->assertEquals(500.00, (float) $invoice->paid_amount);
        $this->assertEquals(650.00, $invoice->remaining());

        // إكمال المبلغ → مدفوعة
        $service->recordPayment($invoice, 650.00, 'bank', 'تحويل');
        $invoice = $invoice->fresh();
        $this->assertEquals('paid', $invoice->status);
        $this->assertEquals(0.0, $invoice->remaining());

        // دفع زائد يرمي استثناءً
        try {
            $service->recordPayment($invoice, 1.00, 'cash');
            $this->fail('كان المتوقع رمي استثناء عند الدفع الزائد.');
        } catch (InvalidArgumentException) {
            $this->assertTrue(true);
        }

        // مبلغ صفر أو سالب يرمي استثناءً
        try {
            $service->recordPayment($invoice, 0, 'cash');
            $this->fail('كان المتوقع رمي استثناء عند مبلغ صفر.');
        } catch (InvalidArgumentException) {
            $this->assertTrue(true);
        }
    }

    public function test_issue_without_lines_throws(): void
    {
        if (! $this->integrationReady()) {
            $this->markTestSkipped('تكامل معلّق: خدمات JournalService / StockService / ZatcaService ووحدتا المحاسبة والمخزون لم تُدمجا بعد.');
        }

        $this->seedDependencies();

        $invoice = Invoice::create([
            'number' => 'INV-'.now()->format('Y').'-0001',
            'customer_id' => $this->customer->id,
            'date' => '2026-12-05',
            'subtotal' => 0, 'vat_amount' => 0, 'total' => 0,
            'paid_amount' => 0, 'status' => 'draft',
        ]);

        $this->expectException(InvalidArgumentException::class);
        app(InvoiceService::class)->issue($invoice);
    }
}
