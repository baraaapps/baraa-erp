<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\JournalEntry;
use App\Models\Product;
use App\Models\User;
use App\Services\InstallmentService;
use App\Services\InvoiceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use InvalidArgumentException;
use Tests\TestCase;

class InstallmentsFlowTest extends TestCase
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

    public function test_installments_pages_return_200(): void
    {
        $plan = app(InstallmentService::class)->createPlan($this->issuedInvoice(), 3, '2026-12-10');

        $this->get(route('installments.index'))->assertOk()->assertSee('خطط التقسيط');
        $this->get(route('installments.create'))->assertOk()->assertSee('خطة تقسيط جديدة');
        $this->get(route('installments.show', $plan))->assertOk()->assertSee($plan->number)->assertSee('التحصيل');
    }

    public function test_create_plan_via_http(): void
    {
        $invoice = $this->issuedInvoice();

        $response = $this->post(route('installments.store'), [
            'invoice_id' => $invoice->id,
            'installments_count' => 3,
            'first_due_date' => '2026-12-10',
            'down_payment' => 0,
        ]);

        $response->assertRedirect();
        $plan = \App\Models\InstallmentPlan::firstOrFail();
        $this->assertSame('IP-2026-0001', $plan->number);
        $this->assertSame(6897.70, round($plan->installments->sum('amount'), 2));
        $this->assertSame([2299.23, 2299.23, 2299.24], $plan->installments->pluck('amount')->map(fn ($a) => (float) $a)->all());
    }

    public function test_collect_marks_paid_and_posts_balanced_journal(): void
    {
        $invoice = $this->issuedInvoice();
        $plan = app(InstallmentService::class)->createPlan($invoice, 3, '2026-12-10');
        $first = $plan->installments->first();

        $payment = app(InstallmentService::class)->collect($first, 2299.23, 'cash');

        $this->assertSame('paid', $first->fresh()->status);
        $this->assertSame('2026-12-05', $first->fresh()->paid_date->format('Y-m-d'));
        $this->assertSame($payment->id, $first->fresh()->invoice_payment_id);
        $this->assertSame(2299.23, (float) $payment->amount);

        // القيد متوازن: مدين 1010 / دائن 1030
        $entry = JournalEntry::where('reference_type', 'invoice_payment')
            ->where('reference_id', $invoice->id)->latest('id')->firstOrFail();
        $this->assertSame($entry->totalDebit(), $entry->totalCredit());
        $this->assertSame(2299.23, $entry->totalDebit());

        // الفاتورة مدفوعة جزئيًا ورصيد العميل انخفض
        $this->assertSame('partially_paid', $invoice->fresh()->status);
        $this->assertSame(2299.23, (float) $invoice->fresh()->paid_amount);
        $this->assertSame(4598.47, $invoice->fresh()->customer->balance());
    }

    public function test_collect_via_http(): void
    {
        $plan = app(InstallmentService::class)->createPlan($this->issuedInvoice(), 2, '2026-12-10');
        $first = $plan->installments->first();

        $response = $this->post(route('installments.collect', $first), [
            'amount' => 3448.85,
            'method' => 'bank',
        ]);

        $response->assertRedirect(route('installments.show', $plan));
        $this->assertSame('paid', $first->fresh()->status);
    }

    public function test_overpay_is_rejected(): void
    {
        $plan = app(InstallmentService::class)->createPlan($this->issuedInvoice(), 3, '2026-12-10');
        $first = $plan->installments->first();

        $this->expectException(InvalidArgumentException::class);
        app(InstallmentService::class)->collect($first, 2299.24, 'cash'); // زيادة سنت واحد
    }

    public function test_underpay_is_rejected(): void
    {
        $plan = app(InstallmentService::class)->createPlan($this->issuedInvoice(), 3, '2026-12-10');
        $first = $plan->installments->first();

        try {
            app(InstallmentService::class)->collect($first, 2000.00, 'cash');
            $this->fail('كان يجب رفض التحصيل بأقل من مبلغ القسط.');
        } catch (InvalidArgumentException) {
            $this->assertSame('pending', $first->fresh()->status);
            $this->assertSame(0, $first->fresh()->plan->invoice->payments()->count());
        }
    }

    public function test_out_of_order_collect_is_rejected(): void
    {
        $plan = app(InstallmentService::class)->createPlan($this->issuedInvoice(), 3, '2026-12-10');
        $second = $plan->installments->where('sequence', 2)->firstOrFail();

        $this->expectException(InvalidArgumentException::class);
        app(InstallmentService::class)->collect($second, (float) $second->amount, 'cash');
    }

    public function test_collecting_paid_installment_is_rejected(): void
    {
        $service = app(InstallmentService::class);
        $plan = $service->createPlan($this->issuedInvoice(), 2, '2026-12-10');
        $first = $plan->installments->first();
        $service->collect($first, (float) $first->amount, 'cash');

        $this->expectException(InvalidArgumentException::class);
        $service->collect($first->fresh(), (float) $first->amount, 'cash');
    }

    public function test_invoice_status_transitions_to_paid_and_plan_completes(): void
    {
        $service = app(InstallmentService::class);
        $invoice = $this->issuedInvoice();
        $plan = $service->createPlan($invoice, 2, '2026-12-10');

        $service->collect($plan->installments->first(), 3448.85, 'cash');
        $this->assertSame('partially_paid', $invoice->fresh()->status);
        $this->assertSame('active', $plan->fresh()->status);

        $service->collect($plan->installments->where('sequence', 2)->first(), 3448.85, 'cash');
        $this->assertSame('paid', $invoice->fresh()->status);
        $this->assertSame('completed', $plan->fresh()->status);
        $this->assertSame(0.0, $plan->fresh()->remainingAmount());
    }

    public function test_overdue_installments_flagged_on_list_and_dashboard(): void
    {
        $plan = app(InstallmentService::class)->createPlan($this->issuedInvoice(), 3, '2026-11-01');

        // الأول والثاني متأخران (2026-11-01 و2026-12-01) والثالث قادم
        $this->get(route('installments.index'))
            ->assertOk()
            ->assertSee('متأخر')
            ->assertSee($plan->number);
        $this->get(route('installments.index', ['status' => 'overdue']))
            ->assertOk()
            ->assertSee($plan->number);

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertSee('أقساط متأخرة')
            ->assertSee('أقساط مستحقة خلال 7 أيام');
    }

    public function test_invoice_show_displays_plan_schedule(): void
    {
        $invoice = $this->issuedInvoice();
        $plan = app(InstallmentService::class)->createPlan($invoice, 3, '2026-12-10');

        $this->get(route('sales.invoices.show', $invoice))
            ->assertOk()
            ->assertSee('خطة التقسيط')
            ->assertSee($plan->number)
            ->assertSee('2,299.23');
    }

    public function test_manual_payment_on_planned_invoice_is_rejected(): void
    {
        $invoice = $this->issuedInvoice();
        app(InstallmentService::class)->createPlan($invoice, 3, '2026-12-10');

        $response = $this->post(route('sales.invoices.payments.store', $invoice), [
            'amount' => 1000,
            'method' => 'cash',
        ]);

        $response->assertRedirect();
        $this->assertSame(0.0, (float) $invoice->fresh()->paid_amount);
        $this->assertSame(0, $invoice->fresh()->payments()->count());
    }

    public function test_warehouse_user_cannot_access_installments(): void
    {
        $warehouse = User::where('email', 'warehouse@baraaapps.com')->firstOrFail();
        $this->actingAs($warehouse);

        $this->get(route('installments.index'))->assertForbidden();
        $this->post(route('installments.store'), [
            'invoice_id' => 1, 'installments_count' => 3, 'first_due_date' => '2026-12-10',
        ])->assertForbidden();
        $this->assertSame(0, \App\Models\InstallmentPlan::count());
    }

    public function test_sales_user_can_create_and_collect(): void
    {
        $sales = User::where('email', 'sales@baraaapps.com')->firstOrFail();
        $this->actingAs($sales);

        $invoice = $this->issuedInvoice();
        $this->post(route('installments.store'), [
            'invoice_id' => $invoice->id,
            'installments_count' => 2,
            'first_due_date' => '2026-12-10',
        ])->assertRedirect();

        $plan = \App\Models\InstallmentPlan::firstOrFail();
        $this->post(route('installments.collect', $plan->installments->first()), [
            'amount' => 3448.85,
            'method' => 'cash',
        ])->assertRedirect();
        $this->assertSame('paid', $plan->installments->first()->fresh()->status);
    }
}
