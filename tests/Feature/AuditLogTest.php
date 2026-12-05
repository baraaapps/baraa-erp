<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\Employee;
use App\Models\Invoice;
use App\Models\JournalEntry;
use App\Models\Payroll;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * سجل التدقيق: يُكتب تلقائيًا عند الإنشاء/التعديل/الحذف في النماذج الأساسية،
 * وصفحة السجل قابلة للتصفية ومحمية بصلاحية audit.view.
 */
class AuditLogTest extends TestCase
{
    use RefreshDatabase;

    protected function customer(): Customer
    {
        return Customer::create(['name' => 'شركة النور للتجارة', 'city' => 'الرياض']);
    }

    public function test_create_writes_audit_entry_with_user(): void
    {
        $product = Product::create([
            'sku' => 'P-001', 'name' => 'لابتوب اختبار',
            'cost_price' => 2000, 'sale_price' => 2999,
        ]);

        $log = AuditLog::where('model_type', Product::class)->where('model_id', $product->id)->firstOrFail();
        $this->assertEquals('created', $log->action);
        $this->assertEquals(User::where('email', 'admin@baraaapps.com')->first()->id, $log->user_id);
        $this->assertEquals('لابتوب اختبار', $log->new_values['name']);
        $this->assertNull($log->old_values);
    }

    public function test_update_writes_old_and_new_values(): void
    {
        $product = Product::create([
            'sku' => 'P-002', 'name' => 'شاشة اختبار',
            'cost_price' => 450, 'sale_price' => 649,
        ]);
        AuditLog::query()->delete();

        $product->update(['sale_price' => 699]);

        $log = AuditLog::where('model_type', Product::class)->where('model_id', $product->id)->firstOrFail();
        $this->assertEquals('updated', $log->action);
        $this->assertEquals(649, (int) $log->old_values['sale_price']);
        $this->assertEquals(699, (int) $log->new_values['sale_price']);
        $this->assertArrayNotHasKey('name', $log->new_values); // فقط الحقول المتغيرة
    }

    public function test_delete_writes_audit_entry(): void
    {
        $department = \App\Models\Department::create(['name' => 'الإدارة']);
        $employee = Employee::create([
            'employee_no' => 'EMP-TEST-1', 'name' => 'موظف اختبار',
            'nationality' => 'saudi', 'department_id' => $department->id, 'basic_salary' => 5000,
        ]);
        AuditLog::query()->delete();

        $employee->delete();

        $log = AuditLog::where('model_type', Employee::class)->where('model_id', $employee->id)->firstOrFail();
        $this->assertEquals('deleted', $log->action);
        $this->assertEquals('موظف اختبار', $log->old_values['name']);
        $this->assertNull($log->new_values);
    }

    public function test_invoice_and_journal_entry_and_payroll_are_audited(): void
    {
        $customer = $this->customer();

        $invoice = Invoice::create([
            'number' => 'INV-2026-0001', 'customer_id' => $customer->id,
            'date' => '2026-12-05', 'subtotal' => 1000, 'vat_amount' => 150,
            'total' => 1150, 'status' => 'draft',
        ]);
        $this->assertTrue(AuditLog::where('model_type', Invoice::class)->where('model_id', $invoice->id)->where('action', 'created')->exists());

        $entry = JournalEntry::create([
            'number' => 'JE-2026-0001', 'date' => '2026-12-05', 'description' => 'قيد اختبار',
        ]);
        $this->assertTrue(AuditLog::where('model_type', JournalEntry::class)->where('model_id', $entry->id)->where('action', 'created')->exists());

        $department = \App\Models\Department::create(['name' => 'الإدارة']);
        $employee = Employee::create([
            'employee_no' => 'EMP-TEST-2', 'name' => 'موظف راتب',
            'nationality' => 'saudi', 'department_id' => $department->id, 'basic_salary' => 6000,
        ]);
        $payroll = Payroll::create([
            'employee_id' => $employee->id, 'month' => '2026-11',
            'basic_salary' => 6000, 'allowances' => 500, 'gross' => 6500,
            'gosi_employee' => 650, 'gosi_employer' => 780, 'net' => 5850, 'status' => 'draft',
        ]);
        $this->assertTrue(AuditLog::where('model_type', Payroll::class)->where('model_id', $payroll->id)->where('action', 'created')->exists());

        // تعديل الراتب يُسجَّل أيضًا
        $payroll->update(['status' => 'paid']);
        $this->assertTrue(AuditLog::where('model_type', Payroll::class)->where('model_id', $payroll->id)->where('action', 'updated')->exists());
    }

    public function test_audit_page_requires_permission_and_shows_entries(): void
    {
        $product = Product::create([
            'sku' => 'P-003', 'name' => 'منتج للسجل',
            'cost_price' => 100, 'sale_price' => 150,
        ]);

        $this->get(route('audit.index'))->assertOk()->assertSee('سجل التدقيق')->assertSee('منتج للسجل')->assertSee('إنشاء');

        $this->actingAs(User::where('email', 'warehouse@baraaapps.com')->first())
            ->get(route('audit.index'))
            ->assertForbidden();
    }

    public function test_audit_page_filters_by_action_and_model(): void
    {
        $product = Product::create([
            'sku' => 'P-004', 'name' => 'منتج تصفية',
            'cost_price' => 100, 'sale_price' => 150,
        ]);
        $product->update(['sale_price' => 175]);
        $product->delete();

        $this->get(route('audit.index', ['action' => 'deleted']))
            ->assertOk()->assertSee('حذف')->assertSee('منتج تصفية')->assertDontSee('سجل جديد');

        $this->get(route('audit.index', ['model_type' => Product::class, 'action' => 'created']))
            ->assertOk()->assertSee('سجل جديد')->assertDontSee('حُذف السجل');

        $this->get(route('audit.index', ['model_type' => Invoice::class]))
            ->assertOk()->assertSee('لا توجد أحداث مطابقة');

        // فلتر التاريخ: اليوم يطابق، وغدًا لا يطابق
        $this->get(route('audit.index', ['date_from' => now()->format('Y-m-d')]))
            ->assertOk()->assertSee('منتج تصفية');
        $this->get(route('audit.index', ['date_from' => now()->addDay()->format('Y-m-d')]))
            ->assertOk()->assertDontSee('منتج تصفية');
    }
}
