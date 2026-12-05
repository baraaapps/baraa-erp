<?php

namespace Tests\Unit;

use App\Mail\NotificationMail;
use App\Models\Customer;
use App\Models\Employee;
use App\Models\Installment;
use App\Models\Invoice;
use App\Models\Notification;
use App\Models\Payroll;
use App\Models\Product;
use App\Models\User;
use App\Services\InstallmentService;
use App\Services\InvoiceService;
use App\Services\NotificationService;
use App\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class NotificationServiceTest extends TestCase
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

    protected function service(): NotificationService
    {
        return app(NotificationService::class);
    }

    /** فاتورة مصدرة مستحقة في الماضي (متأخرة) بلا دفعات. */
    protected function overdueInvoice(): Invoice
    {
        $customer = Customer::create(['name' => 'شركة النور للتجارة', 'city' => 'الرياض']);
        $product = Product::where('name', 'لابتوب HP 250')->firstOrFail();
        $service = app(InvoiceService::class);

        $invoice = Invoice::create([
            'number' => $service->nextNumber(),
            'customer_id' => $customer->id,
            'date' => '2026-10-01',
            'due_date' => '2026-11-01',
            'subtotal' => 2999,
            'vat_amount' => 449.85,
            'total' => 3448.85,
            'paid_amount' => 0,
            'status' => 'draft',
        ]);
        $invoice->lines()->create([
            'product_id' => $product->id,
            'description' => 'لابتوب HP 250',
            'quantity' => 1,
            'unit_price' => 2999,
            'vat_rate' => 15,
            'line_total' => 2999,
        ]);
        $service->issue($invoice->fresh());

        return $invoice->fresh();
    }

    /** المخزون المنخفض يولّد إشعارًا لكل مستلِم، ولا يتكرر عند إعادة الفحص. */
    public function test_low_stock_creates_notification_and_dedupes_on_rescan(): void
    {
        Mail::fake();
        $mouse = Product::where('name', 'ماوس لاسلكي')->firstOrFail();
        app(StockService::class)->move($mouse->id, 1, 46, 'out', 'test', 1);

        $this->assertSame(4, app(StockService::class)->currentStock($mouse->id));

        $created = $this->service()->scanLowStock();

        // المستلِمون: مدير النظام + أمين المستودع = صفان.
        $this->assertSame(2, $created);
        $this->assertSame(2, Notification::where('type', 'low_stock')->count());
        $note = Notification::where('type', 'low_stock')->firstOrFail();
        $this->assertStringContainsString('ماوس لاسلكي', $note->title);
        $this->assertStringContainsString('4', $note->message);
        $this->assertSame('warning', $note->severity);
        $this->assertSame(route('inventory.products.show', $mouse->id), $note->url);

        // إعادة الفحص: لا إشعار جديد لنفس المنتج والمستلِم.
        $this->assertSame(0, $this->service()->scanLowStock());
        $this->assertSame(2, Notification::where('type', 'low_stock')->count());
    }

    /** لا إشعار مخزون عندما يكون المخزون فوق حد إعادة الطلب. */
    public function test_no_low_stock_notification_when_stock_is_fine(): void
    {
        $this->assertSame(0, $this->service()->scanLowStock());
        $this->assertSame(0, Notification::count());
    }

    /** مخزون صفر = خطورة danger. */
    public function test_zero_stock_is_danger(): void
    {
        Mail::fake();
        $fridge = Product::where('name', 'ثلاجة صغيرة')->firstOrFail();
        app(StockService::class)->move($fridge->id, 1, 6, 'out', 'test', 1);

        $this->service()->scanLowStock();

        $note = Notification::where('type', 'low_stock')->where('related_id', $fridge->id)->firstOrFail();
        $this->assertSame('danger', $note->severity);
        $this->assertStringContainsString('0', $note->message);
    }

    /** الفاتورة المتأخرة تُكتشف من أعمار العملاء، والمسودة والمدفوعة لا. */
    public function test_overdue_invoice_detection(): void
    {
        Mail::fake();
        $invoice = $this->overdueInvoice();

        $created = $this->service()->scanOverdueInvoices();

        // المستلِمون: مدير + محاسب + مندوب مبيعات = 3 صفوف.
        $this->assertSame(3, $created);
        $note = Notification::where('type', 'overdue_invoice')->firstOrFail();
        $this->assertStringContainsString($invoice->number, $note->title);
        $this->assertStringContainsString('34', $note->message); // 34 يوم تأخير (2026-11-01 → 2026-12-05)
        $this->assertStringContainsString('3,448.85', $note->message);
        $this->assertSame('danger', $note->severity); // أكثر من 30 يومًا
        $this->assertSame(route('sales.invoices.show', $invoice->id), $note->url);

        $this->assertSame(0, $this->service()->scanOverdueInvoices());
        $this->assertSame(3, Notification::where('type', 'overdue_invoice')->count());
    }

    public function test_draft_and_paid_invoices_produce_no_overdue_notification(): void
    {
        Mail::fake();
        // مسودة مستحقة في الماضي.
        $customer = Customer::create(['name' => 'عميل مسودة', 'city' => 'الرياض']);
        $product = Product::where('name', 'لابتوب HP 250')->firstOrFail();
        $service = app(InvoiceService::class);
        Invoice::create([
            'number' => $service->nextNumber(),
            'customer_id' => $customer->id,
            'date' => '2026-10-01',
            'due_date' => '2026-11-01',
            'subtotal' => 2999, 'vat_amount' => 449.85, 'total' => 3448.85,
            'paid_amount' => 0, 'status' => 'draft',
        ])->lines()->create([
            'product_id' => $product->id, 'description' => 'لابتوب HP 250',
            'quantity' => 1, 'unit_price' => 2999, 'vat_rate' => 15, 'line_total' => 2999,
        ]);

        $this->assertSame(0, $this->service()->scanOverdueInvoices());

        // الفاتورة المتأخرة نفسها بعد دفعها كاملة تختفي من الفحص.
        $invoice = $this->overdueInvoice();
        $this->service()->scanOverdueInvoices();
        $this->assertSame(3, Notification::where('type', 'overdue_invoice')->count());
        $service->recordPayment($invoice->fresh(), (float) $invoice->total, 'cash');
        Notification::query()->delete();
        $this->assertSame(0, $this->service()->scanOverdueInvoices());
    }

    /** الرواتب: لا رواتب للشهر الحالي = إشعار؛ وبعد إنشائها يختفي. */
    public function test_payroll_due_detection(): void
    {
        Mail::fake();
        $this->seed(\Database\Seeders\HrSeeder::class);
        $active = Employee::where('is_active', true)->count();
        $this->assertGreaterThan(0, $active);
        $this->assertSame(0, Payroll::where('month', '2026-12')->count());

        $created = $this->service()->scanPayrollDue();

        // المستلِمون: مدير + محاسب = صفان.
        $this->assertSame(2, $created);
        $note = Notification::where('type', 'payroll_due')->firstOrFail();
        $this->assertStringContainsString('2026-12', $note->title);
        $this->assertStringContainsString((string) $active, $note->message);
        $this->assertSame(route('hr.payrolls'), $note->url);
        $this->assertSame('payroll_month', $note->related_type);
        $this->assertNull($note->related_id);

        // إعادة الفحص بلا رواتب جديدة: لا تكرار.
        $this->assertSame(0, $this->service()->scanPayrollDue());

        // بعد إنشاء راتب للشهر الحالي: لا إشعار جديد.
        Notification::query()->delete();
        app(\App\Services\PayrollService::class)->compute(Employee::firstOrFail(), '2026-12');
        $this->assertSame(0, $this->service()->scanPayrollDue());
    }

    public function test_payroll_due_skipped_when_no_active_employees(): void
    {
        $this->assertSame(0, Employee::count());
        $this->assertSame(0, $this->service()->scanPayrollDue());
    }

    /** القسط المتأخر يُكتشف من حالة القسط المحسوبة، والقسط المدفوع لا. */
    public function test_overdue_installment_detection(): void
    {
        Mail::fake();
        $invoice = $this->overdueInvoice();
        $plan = app(InstallmentService::class)->createPlan($invoice->fresh(), 2, '2026-10-05');
        $first = $plan->installments()->where('sequence', 1)->firstOrFail();
        $this->assertTrue($first->isOverdue(Carbon::parse('2026-12-05')));

        $created = $this->service()->scanOverdueInstallments();

        // قسطان متأخران (2026-10-05 و2026-11-05) × 3 مستلِمين = 6 صفوف.
        $this->assertSame(6, $created);
        $note = Notification::where('type', 'overdue_installment')
            ->where('related_id', $first->id)->firstOrFail();
        $this->assertStringContainsString($plan->number, $note->title);
        $this->assertStringContainsString(number_format((float) $first->amount, 2), $note->message);
        $this->assertSame(route('installments.show', $plan->id), $note->url);

        $this->assertSame(0, $this->service()->scanOverdueInstallments());

        // بعد تحصيل القسط الأول: لا إشعار جديد (الثاني أُخطر به من قبل،
        // والأول صار مدفوعًا فلا يظهر في الفحص).
        app(InstallmentService::class)->collect(
            $first->fresh(), (float) $first->amount, 'cash'
        );
        $this->assertSame(0, $this->service()->scanOverdueInstallments());
        $this->assertSame(6, Notification::where('type', 'overdue_installment')->count());

        // خطة بأقساط مستقبلية (غير متأخرة) لا تولّد إشعارًا.
        $futureInvoice = $this->overdueInvoice();
        $futurePlan = app(InstallmentService::class)->createPlan($futureInvoice->fresh(), 2, '2027-01-05');
        $this->assertSame(0, $this->service()->scanOverdueInstallments());
        $this->assertSame(6, Notification::where('type', 'overdue_installment')->count());
    }

    /** البريد: مع مشغّل log يُسجَّل البريد بالمحتوى الصحيح في سجل النظام. */
    public function test_email_is_logged_with_correct_content_using_log_driver(): void
    {
        config(['mail.default' => 'log']);
        app()->forgetInstance('mail.manager');

        $product = Product::create([
            'sku' => 'TEST-MAIL-001', 'name' => 'منتج اختبار البريد الفريد',
            'cost_price' => 10, 'sale_price' => 15, 'reorder_level' => 5, 'is_active' => true,
        ]);
        app(StockService::class)->move($product->id, 1, 3, 'in', 'test', 1);

        $this->service()->scanLowStock();

        $warehouse = User::where('email', 'warehouse@baraaapps.com')->firstOrFail();
        $note = Notification::where('type', 'low_stock')
            ->where('related_id', $product->id)
            ->where('user_id', $warehouse->id)->firstOrFail();
        $this->assertNotNull($note->email_sent_at);
        $this->assertSame(['warehouse@baraaapps.com'], $note->emailRecipientsList());

        $log = file_get_contents(storage_path('logs/laravel.log'));
        // سطر الموضوع في السجل مشفَّر Q-encoding (=?utf-8?Q?...) لأنه
        // عنوان بريد — نستخرج آخر سطر Subject (مع سطوره المطوية)
        // ونفك ترميزه وحده.
        preg_match_all('/^Subject: (.*(?:\n [^\n]*)*)/m', $log, $matches);
        $subject = '';
        foreach ($matches[1] as $rawSubject) {
            $unfolded = trim(preg_replace('/\r\n[ \t]|\n[ \t]|\r[ \t]/', ' ', $rawSubject));
            try {
                $decoded = @iconv_mime_decode($unfolded, ICONV_MIME_DECODE_CONTINUE_ON_ERROR, 'UTF-8');
            } catch (\Throwable) {
                continue; // سطر موضوع قديم مشوَّه في السجل — يُتخطى
            }
            if (is_string($decoded) && $decoded !== '') {
                $subject = $decoded;
            }
        }
        $this->assertSame('[براعة ERP] مخزون منخفض: منتج اختبار البريد الفريد', $subject);
        $this->assertStringContainsString('منتج اختبار البريد الفريد', $log);
        $this->assertStringContainsString('warehouse@baraaapps.com', $log);
    }

    /** البريد يذهب لأمين المستودع للمخزون، وللمدير والمحاسب للتنبيهات المالية. */
    public function test_email_recipients_by_type(): void
    {
        Mail::fake();
        $this->overdueInvoice();

        $this->service()->scanOverdueInvoices();

        // البريد يُرسل للمدير والمحاسب فقط (مندوب المبيعات يرى الإشعار
        // داخل التطبيق بلا بريد) = رسالتان.
        Mail::assertSent(NotificationMail::class, 2);
        $sentTo = [];
        foreach (Mail::sent(NotificationMail::class) as $sent) {
            $sentTo[] = $sent->to[0]['address'] ?? null;
        }
        sort($sentTo);
        $this->assertSame(
            ['accountant@baraaapps.com', 'admin@baraaapps.com'],
            array_values(array_unique($sentTo))
        );
        // البريد الفعلي (وليس داخل التطبيق فقط): المدير والمحاسب — لا مندوب المبيعات.
        $mailed = Notification::where('type', 'overdue_invoice')->whereNotNull('email_sent_at')->get();
        $this->assertSame(2, $mailed->count());
        $this->assertSame(
            ['accountant@baraaapps.com', 'admin@baraaapps.com'],
            $mailed->map(fn ($n) => $n->user->email)->sort()->values()->all()
        );
    }

    /** تعليم كمقروء (واحد) — حالة القراءة خاصة بالمستلِم. */
    public function test_mark_as_read_is_per_user(): void
    {
        Mail::fake();
        $mouse = Product::where('name', 'ماوس لاسلكي')->firstOrFail();
        app(StockService::class)->move($mouse->id, 1, 46, 'out', 'test', 1);
        $this->service()->scanLowStock();

        $admin = User::where('email', 'admin@baraaapps.com')->firstOrFail();
        $warehouse = User::where('email', 'warehouse@baraaapps.com')->firstOrFail();

        $adminNote = Notification::where('user_id', $admin->id)->where('type', 'low_stock')->firstOrFail();
        $adminNote->markAsRead();

        $this->assertNotNull($adminNote->fresh()->read_at);
        $this->assertNull(Notification::where('user_id', $warehouse->id)->where('type', 'low_stock')->firstOrFail()->read_at);
        $this->assertSame(1, $this->service()->unreadCount($warehouse));
        $this->assertSame(0, $this->service()->unreadCount($admin));
    }
}
