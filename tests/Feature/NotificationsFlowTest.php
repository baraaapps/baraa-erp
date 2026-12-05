<?php

namespace Tests\Feature;

use App\Mail\NotificationMail;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Notification;
use App\Models\Product;
use App\Models\User;
use App\Services\InstallmentService;
use App\Services\InvoiceService;
use App\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class NotificationsFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\AccountingSeeder::class);
        $this->seed(\Database\Seeders\InventorySeeder::class);
        $this->seed(\Database\Seeders\HrSeeder::class);
        Carbon::setTestNow('2026-12-05');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    protected function user(string $email): User
    {
        return User::where('email', $email)->firstOrFail();
    }

    /** بناء كل الحالات الأربع دفعة واحدة (مخزون + فاتورة + رواتب + قسط). */
    protected function seedAllFour(): void
    {
        Mail::fake();
        $mouse = Product::where('name', 'ماوس لاسلكي')->firstOrFail();
        app(StockService::class)->move($mouse->id, 1, 46, 'out', 'test', 1);

        $customer = Customer::create(['name' => 'شركة النور للتجارة', 'city' => 'الرياض']);
        $laptop = Product::where('name', 'لابتوب HP 250')->firstOrFail();
        $service = app(InvoiceService::class);
        $invoice = Invoice::create([
            'number' => $service->nextNumber(),
            'customer_id' => $customer->id,
            'date' => '2026-10-01',
            'due_date' => '2026-11-01',
            'subtotal' => 2999, 'vat_amount' => 449.85, 'total' => 3448.85,
            'paid_amount' => 0, 'status' => 'draft',
        ]);
        $invoice->lines()->create([
            'product_id' => $laptop->id, 'description' => 'لابتوب HP 250',
            'quantity' => 1, 'unit_price' => 2999, 'vat_rate' => 15, 'line_total' => 2999,
        ]);
        $service->issue($invoice->fresh());
        app(InstallmentService::class)->createPlan($invoice->fresh(), 2, '2026-10-05');

        app(\App\Services\NotificationService::class)->scanAll();
    }

    public function test_notifications_page_loads_empty(): void
    {
        $this->get(route('notifications.index'))
            ->assertOk()
            ->assertSee('مركز الإشعارات')
            ->assertSee('لا توجد إشعارات مطابقة');
    }

    public function test_scan_button_creates_all_four_types(): void
    {
        $this->seedAllFour();

        $response = $this->post(route('notifications.scan'));
        $response->assertRedirect();
        // الفحص الثاني لا يولّد جديدًا (منع التكرار).
        $response->assertSessionHas('success');

        $admin = $this->user('admin@baraaapps.com');
        $notes = Notification::where('user_id', $admin->id)->get();
        // المدير: مخزون 1 + فاتورة 1 + رواتب 1 + قسطان متأخران 2 = 5 صفوف.
        $this->assertSame(5, $notes->count());
        $this->assertSame(
            ['low_stock', 'overdue_installment', 'overdue_invoice', 'payroll_due'],
            $notes->pluck('type')->unique()->sort()->values()->all()
        );

        $this->get(route('notifications.index'))
            ->assertOk()
            ->assertSee('مخزون منخفض')
            ->assertSee('فاتورة متأخرة')
            ->assertSee('رواتب شهر 2026-12')
            ->assertSee('قسط متأخر');
    }

    public function test_filters_by_type_and_read_status(): void
    {
        $this->seedAllFour();
        $admin = $this->user('admin@baraaapps.com');
        $stockNote = Notification::where('user_id', $admin->id)->where('type', 'low_stock')->firstOrFail();
        $stockNote->markAsRead();

        $this->get(route('notifications.index', ['type' => 'low_stock']))
            ->assertOk()->assertSee('ماوس لاسلكي')->assertDontSee('موظفًا نشطًا'); // نص رسالة الرواتب يظهر في الجدول فقط، لا في الجرس
        $this->get(route('notifications.index', ['status' => 'unread']))
            ->assertOk()->assertDontSee('ماوس لاسلكي')->assertSee('فاتورة متأخرة');
        $this->get(route('notifications.index', ['status' => 'read']))
            ->assertOk()->assertSee('ماوس لاسلكي')->assertDontSee('شركة النور للتجارة');
    }

    public function test_mark_one_and_mark_all_as_read(): void
    {
        $this->seedAllFour();
        $admin = $this->user('admin@baraaapps.com');
        $this->assertSame(5, $admin->unreadNotificationsCount());

        $note = Notification::where('user_id', $admin->id)->where('type', 'low_stock')->firstOrFail();
        $this->post(route('notifications.read', $note))->assertRedirect();
        $this->assertNotNull($note->fresh()->read_at);
        $this->assertSame(4, $admin->fresh()->unreadNotificationsCount());

        $this->post(route('notifications.read-all'))->assertRedirect();
        $this->assertSame(0, $admin->fresh()->unreadNotificationsCount());
    }

    public function test_go_marks_read_and_redirects_to_related_record(): void
    {
        $this->seedAllFour();
        $admin = $this->user('admin@baraaapps.com');
        $note = Notification::where('user_id', $admin->id)->where('type', 'overdue_invoice')->firstOrFail();

        $response = $this->get(route('notifications.go', $note));
        $response->assertRedirect($note->url);
        $this->assertNotNull($note->fresh()->read_at);
    }

    public function test_permission_scoping_per_role(): void
    {
        $this->seedAllFour();

        // أمين المستودع: المخزون فقط.
        $this->actingAs($this->user('warehouse@baraaapps.com'));
        $this->assertSame(['low_stock'], Notification::where('user_id', $this->user('warehouse@baraaapps.com')->id)->pluck('type')->all());
        $this->get(route('notifications.index'))->assertOk()->assertSee('ماوس لاسلكي')->assertDontSee('فاتورة متأخرة:')->assertDontSee('رواتب شهر');

        // المحاسب: المالية فقط (فاتورة + قسط + رواتب)، بلا مخزون.
        $this->actingAs($this->user('accountant@baraaapps.com'));
        $this->assertSame(
            ['overdue_installment', 'overdue_invoice', 'payroll_due'],
            Notification::where('user_id', $this->user('accountant@baraaapps.com')->id)->pluck('type')->unique()->sort()->values()->all()
        );
        $this->get(route('notifications.index'))->assertOk()->assertDontSee('ماوس لاسلكي')->assertSee('فاتورة متأخرة');

        // مندوب المبيعات: فاتورة + قسط فقط (بلا رواتب وبلا مخزون).
        $this->actingAs($this->user('sales@baraaapps.com'));
        $this->assertSame(
            ['overdue_installment', 'overdue_invoice'],
            Notification::where('user_id', $this->user('sales@baraaapps.com')->id)->pluck('type')->unique()->sort()->values()->all()
        );

        // المدير: كل الأنواع الأربعة (5 صفوف: قسطان متأخران).
        $this->actingAs($this->user('admin@baraaapps.com'));
        $this->assertSame(5, Notification::where('user_id', $this->user('admin@baraaapps.com')->id)->count());
    }

    public function test_user_cannot_read_or_open_another_users_notification(): void
    {
        $this->seedAllFour();
        $adminNote = Notification::where('user_id', $this->user('admin@baraaapps.com')->id)
            ->where('type', 'payroll_due')->firstOrFail();

        $this->actingAs($this->user('warehouse@baraaapps.com'));
        $this->post(route('notifications.read', $adminNote))->assertForbidden();
        $this->get(route('notifications.go', $adminNote))->assertForbidden();
        $this->assertNull($adminNote->fresh()->read_at);
    }

    public function test_guest_redirected_to_login(): void
    {
        auth()->logout();
        $this->get(route('notifications.index'))->assertRedirect(route('login'));
    }

    public function test_artisan_scan_command(): void
    {
        Mail::fake();
        $exit = Artisan::call('notifications:scan');
        $this->assertSame(0, $exit);
        $this->assertStringContainsString('رواتب', Artisan::output());
        // HrSeeder زرع موظفين بلا رواتب ديسمبر → إشعار رواتب للمدير والمحاسب.
        $this->assertSame(2, Notification::where('type', 'payroll_due')->count());
        // بلا مخزون منخفض ولا فواتير متأخرة في هذه البيانات.
        $this->assertSame(0, Notification::where('type', 'low_stock')->count());
        $this->assertSame(0, Notification::where('type', 'overdue_invoice')->count());
    }

    public function test_dashboard_shows_bell_with_unread_count(): void
    {
        $this->seedAllFour();

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertSee('🔔')
            ->assertSee('>5<', false); // شارة الجرس بعدد 5 غير مقروءة للمدير
    }

    public function test_email_sent_with_real_content_on_scan(): void
    {
        $this->seedAllFour();

        Mail::assertSent(NotificationMail::class, function (NotificationMail $mail) {
            return str_contains($mail->notification->title, 'مخزون منخفض')
                && $mail->hasTo('warehouse@baraaapps.com');
        });
    }

    public function test_issuing_invoice_triggers_low_stock_notification(): void
    {
        Mail::fake();
        $mouse = Product::where('name', 'ماوس لاسلكي')->firstOrFail();
        app(StockService::class)->move($mouse->id, 1, 45, 'out', 'test', 1); // 5 متبقٍ = عند الحد

        $customer = Customer::create(['name' => 'عميل البيع', 'city' => 'الرياض']);
        $service = app(InvoiceService::class);
        $invoice = Invoice::create([
            'number' => $service->nextNumber(),
            'customer_id' => $customer->id,
            'date' => '2026-12-05', 'due_date' => '2027-01-04',
            'subtotal' => 79, 'vat_amount' => 11.85, 'total' => 90.85,
            'paid_amount' => 0, 'status' => 'draft',
        ]);
        $invoice->lines()->create([
            'product_id' => $mouse->id, 'description' => 'ماوس لاسلكي',
            'quantity' => 1, 'unit_price' => 79, 'vat_rate' => 15, 'line_total' => 79,
        ]);

        // قبل الإصدار: المخزون 5 = عند الحد → الإصدار ينزله إلى 4.
        $this->assertSame(0, Notification::where('type', 'low_stock')->count());
        $service->issue($invoice->fresh());

        $this->assertSame(4, app(StockService::class)->currentStock($mouse->id));
        $this->assertSame(2, Notification::where('type', 'low_stock')->count());
    }
}
