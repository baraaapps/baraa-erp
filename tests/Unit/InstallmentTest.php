<?php

namespace Tests\Unit;

use App\Models\Customer;
use App\Models\Installment;
use App\Models\InstallmentPlan;
use App\Models\Invoice;
use App\Models\Product;
use App\Services\InstallmentService;
use App\Services\InvoiceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use InvalidArgumentException;
use Tests\TestCase;

class InstallmentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\AccountingSeeder::class);
        $this->seed(\Database\Seeders\InventorySeeder::class);
        Carbon::setTestNow('2026-12-05');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** فاتورة مصدرة (لابتوبان = 6,897.70 ر.س) بلا دفعات. */
    protected function issuedInvoice(): Invoice
    {
        $customer = Customer::create(['name' => 'شركة النور للتجارة', 'city' => 'الرياض']);
        $product = Product::where('name', 'لابتوب HP 250')->firstOrFail();
        $service = app(InvoiceService::class);

        $invoice = Invoice::create([
            'number' => $service->nextNumber(),
            'customer_id' => $customer->id,
            'date' => '2026-12-05',
            'due_date' => '2027-01-04',
            'subtotal' => 2 * 2999,
            'vat_amount' => round(2 * 2999 * 0.15, 2),
            'total' => round(2 * 2999 * 1.15, 2),
            'paid_amount' => 0,
            'status' => 'draft',
        ]);
        $invoice->lines()->create([
            'product_id' => $product->id,
            'description' => 'لابتوب HP 250',
            'quantity' => 2,
            'unit_price' => 2999,
            'vat_rate' => 15,
            'line_total' => 2 * 2999,
        ]);
        $service->issue($invoice->fresh());

        return $invoice->fresh();
    }

    public function test_split_amounts_sum_exactly_with_rounding_on_last(): void
    {
        // 1000 / 3 = 333.33 + 333.33 + 333.34
        $this->assertSame([333.33, 333.33, 333.34], InstallmentService::splitAmounts(1000.00, 3));
        // 6897.70 / 6 = 1149.61 ×5 + 1149.65
        $this->assertSame([1149.61, 1149.61, 1149.61, 1149.61, 1149.61, 1149.65], InstallmentService::splitAmounts(6897.70, 6));
        // قسط واحد = المبلغ كاملاً؛ وقسمة بلا باقٍ تتساوى كلها
        $this->assertSame([500.00], InstallmentService::splitAmounts(500.00, 1));
        $this->assertSame([250.00, 250.00, 250.00, 250.00], InstallmentService::splitAmounts(1000.00, 4));
    }

    public function test_plan_creation_splits_total_exactly(): void
    {
        $plan = app(InstallmentService::class)->createPlan($this->issuedInvoice(), 3, '2026-12-10');

        $this->assertSame('IP-2026-0001', $plan->number);
        $this->assertSame(3, $plan->installments_count);
        $this->assertSame(6897.70, (float) $plan->total_amount);
        $this->assertSame([2299.23, 2299.23, 2299.24], $plan->installments->pluck('amount')->map(fn ($a) => (float) $a)->all());
        $this->assertSame(6897.70, round($plan->installments->sum('amount'), 2));
        $this->assertSame(['2026-12-10', '2027-01-10', '2027-02-10'], $plan->installments->map(fn ($i) => $i->due_date->format('Y-m-d'))->all());
        $this->assertSame('active', $plan->status);
    }

    public function test_down_payment_is_paid_immediately_and_rest_is_split(): void
    {
        $invoice = $this->issuedInvoice();
        $plan = app(InstallmentService::class)->createPlan($invoice, 2, '2026-12-10', 1000.00);

        $this->assertSame(1000.00, (float) $plan->down_payment);
        $this->assertSame(5897.70, (float) $plan->total_amount);
        $this->assertSame([2948.85, 2948.85], $plan->installments->pluck('amount')->map(fn ($a) => (float) $a)->all());
        // الدفعة الأولى سُجّلت دفعة فاتورة فعلية (قيد + مدفوع)
        $this->assertSame(1000.00, (float) $invoice->fresh()->paid_amount);
        $this->assertSame('partially_paid', $invoice->fresh()->status);
    }

    public function test_overdue_is_computed_on_read(): void
    {
        $plan = app(InstallmentService::class)->createPlan($this->issuedInvoice(), 3, '2026-11-01');
        [$first, $second, $third] = $plan->installments->all();

        // اليوم 2026-12-05: الأول (2026-11-01) متأخر، الثاني (2026-12-01) متأخر، الثالث (2027-01-01) مستحق
        $this->assertTrue($first->isOverdue());
        $this->assertTrue($second->isOverdue());
        $this->assertFalse($third->isOverdue());
        $this->assertSame('overdue', $first->computedStatus());
        $this->assertSame('pending', $third->computedStatus());
        $this->assertSame('متأخر', $first->statusLabel());
        $this->assertSame(2, $plan->fresh()->overdueInstallments()->count());
        $this->assertSame(4598.46, $plan->fresh()->overdueAmount());
    }

    public function test_due_soon_window_is_seven_days_including_today(): void
    {
        $plan = app(InstallmentService::class)->createPlan($this->issuedInvoice(), 2, '2026-12-05');
        [$first, $second] = $plan->installments->all();

        $this->assertTrue($first->isDueSoon());   // اليوم نفسه
        $this->assertFalse($second->isDueSoon()); // 2027-01-05 أبعد من 7 أيام
        $this->assertFalse($first->isOverdue());  // مستحق اليوم ليس متأخرًا
    }

    public function test_paid_installment_is_never_overdue(): void
    {
        $service = app(InstallmentService::class);
        $plan = $service->createPlan($this->issuedInvoice(), 2, '2026-11-01');
        $first = $plan->installments->first();
        $service->collect($first, (float) $first->amount, 'cash');

        $this->assertFalse($first->fresh()->isOverdue());
        $this->assertSame('paid', $first->fresh()->computedStatus());
        $this->assertSame('2026-12-05', $first->fresh()->paid_date->format('Y-m-d'));
    }

    public function test_plan_creation_validation(): void
    {
        $service = app(InstallmentService::class);

        // فاتورة مسودة لا تُقسَّط
        $draft = Invoice::create([
            'number' => 'INV-2026-9999', 'customer_id' => Customer::create(['name' => 'عميل اختبار'])->id,
            'date' => '2026-12-05', 'subtotal' => 100, 'vat_amount' => 15, 'total' => 115,
            'paid_amount' => 0, 'status' => 'draft',
        ]);
        $this->expectException(InvalidArgumentException::class);
        $service->createPlan($draft, 3, '2026-12-10');
    }

    public function test_second_active_plan_is_rejected(): void
    {
        $service = app(InstallmentService::class);
        $invoice = $this->issuedInvoice();
        $service->createPlan($invoice, 3, '2026-12-10');

        $this->expectException(InvalidArgumentException::class);
        $service->createPlan($invoice->fresh(), 3, '2026-12-10');
    }

    public function test_invalid_count_is_rejected(): void
    {
        $service = app(InstallmentService::class);

        $this->expectException(InvalidArgumentException::class);
        $service->createPlan($this->issuedInvoice(), 1, '2026-12-10'); // أقل من الحد الأدنى 2
    }

    public function test_down_payment_equal_to_remaining_is_rejected(): void
    {
        $service = app(InstallmentService::class);

        $this->expectException(InvalidArgumentException::class);
        $service->createPlan($this->issuedInvoice(), 3, '2026-12-10', 6897.70); // لا يترك مبلغًا يُقسَّط
    }
}
