<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Employee;
use App\Models\EndOfServiceSettlement;
use App\Models\JournalEntry;
use App\Models\Payroll;
use App\Models\SalaryAdvance;
use Database\Seeders\AccountingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HrFinanceFlowTest extends TestCase
{
    use RefreshDatabase;

    private function seedEmployee(string $hire = '2020-01-01'): Employee
    {
        $dept = Department::create(['name' => 'المبيعات']);

        return Employee::create([
            'employee_no' => 'EMP-001', 'name' => 'أحمد محمد العتيبي', 'nationality' => 'saudi',
            'department_id' => $dept->id, 'job_title' => 'مدير المبيعات',
            'basic_salary' => 9000, 'allowances' => 1500, 'hire_date' => $hire,
            'is_active' => true,
        ]);
    }

    public function test_hr_finance_pages_return_200(): void
    {
        $employee = $this->seedEmployee();

        $this->get(route('hr.advances'))->assertOk()->assertSee('سلف الرواتب');
        $this->get(route('hr.advances.create'))->assertOk()->assertSee('صرف سلفة جديدة');
        $this->get(route('hr.deductions'))->assertOk()->assertSee('الخصومات من الرواتب');
        $this->get(route('hr.deductions.create'))->assertOk()->assertSee('إضافة خصم من راتب');
        $this->get(route('hr.eosb.show', $employee))->assertOk()
            ->assertSee('مكافأة نهاية الخدمة')
            ->assertSee('كيف حُسبت المكافأة؟');
        $this->get(route('hr.employees.show', $employee))->assertOk()
            ->assertSee('السلف والخصومات ونهاية الخدمة');
    }

    public function test_create_advance_via_http_posts_journal(): void
    {
        $this->seed(AccountingSeeder::class);
        $employee = $this->seedEmployee();

        $response = $this->post(route('hr.advances.store'), [
            'employee_id' => $employee->id, 'date' => '2026-11-15',
            'amount' => 6000, 'monthly_repayment' => 1000,
            'payment_method' => 'cash', 'reason' => 'سلفة شخصية',
        ]);

        $advance = SalaryAdvance::first();
        $this->assertNotNull($advance);
        $response->assertRedirect(route('hr.advances.show', $advance));

        $entry = JournalEntry::findOrFail($advance->journal_entry_id);
        $this->assertSame($entry->totalDebit(), $entry->totalCredit());
        $this->assertSame(6000.00, (float) $entry->totalDebit());

        $this->get(route('hr.advances.show', $advance))->assertOk()
            ->assertSee('6,000.00')
            ->assertSee('جدول السداد');
    }

    public function test_create_advance_with_repayment_over_amount_is_rejected(): void
    {
        $this->seed(AccountingSeeder::class);
        $employee = $this->seedEmployee();

        $this->post(route('hr.advances.store'), [
            'employee_id' => $employee->id, 'date' => '2026-11-15',
            'amount' => 1000, 'monthly_repayment' => 1500,
            'payment_method' => 'cash',
        ]);

        $this->assertSame(0, SalaryAdvance::count());
        $this->assertSame(0, JournalEntry::where('reference_type', 'salary_advance')->count());
    }

    public function test_create_deductions_via_http(): void
    {
        $employee = $this->seedEmployee();

        $this->post(route('hr.deductions.store'), [
            'employee_id' => $employee->id, 'type' => 'one_off', 'reason' => 'تلفيات معدات',
            'monthly_amount' => 500, 'start_date' => '2026-11-20',
        ])->assertRedirect(route('hr.deductions'));

        $this->post(route('hr.deductions.store'), [
            'employee_id' => $employee->id, 'type' => 'recurring', 'reason' => 'قسط قرض',
            'monthly_amount' => 300, 'total_amount' => 1800, 'start_date' => '2026-11-01',
        ])->assertRedirect(route('hr.deductions'));

        $this->assertSame(2, \App\Models\Deduction::count());
        $this->get(route('hr.deductions'))->assertOk()
            ->assertSee('تلفيات معدات')
            ->assertSee('قسط قرض');
    }

    public function test_payroll_run_itemizes_advances_and_deductions(): void
    {
        $this->seed(AccountingSeeder::class);
        $employee = $this->seedEmployee();

        $this->post(route('hr.advances.store'), [
            'employee_id' => $employee->id, 'date' => '2026-11-15',
            'amount' => 6000, 'monthly_repayment' => 1000,
            'payment_method' => 'cash', 'reason' => 'سلفة شخصية',
        ]);
        $this->post(route('hr.deductions.store'), [
            'employee_id' => $employee->id, 'type' => 'one_off', 'reason' => 'تلفيات معدات',
            'monthly_amount' => 500, 'start_date' => '2026-11-20',
        ]);

        $this->post(route('hr.payrolls.generate'), ['month' => '2026-11'])
            ->assertRedirect(route('hr.payrolls', ['month' => '2026-11']));

        $payroll = Payroll::where('month', '2026-11')->first();
        // 10500 − 1050 − 1000 − 500 = 7950.
        $this->assertSame(7950.00, (float) $payroll->net);
        $this->assertSame(1000.00, (float) $payroll->advance_repayment);
        $this->assertSame(500.00, (float) $payroll->deductions_total);

        $this->get(route('hr.payrolls.show', $payroll))->assertOk()
            ->assertSee('استرداد سلفة')
            ->assertSee('تلفيات معدات')
            ->assertSee('7,950.00');

        $this->post(route('hr.payrolls.pay', $payroll))->assertRedirect(route('hr.payrolls.show', $payroll));
        $entry = JournalEntry::where('reference_type', 'payroll')->where('reference_id', $payroll->id)->first();
        $this->assertNotNull($entry);
        $this->assertSame($entry->totalDebit(), $entry->totalCredit());
        $this->assertSame(11760.00, (float) $entry->totalDebit());
    }

    public function test_settle_via_http_and_payroll_shows_eosb(): void
    {
        $this->seed(AccountingSeeder::class);
        $employee = $this->seedEmployee('2020-01-01');

        $response = $this->post(route('hr.eosb.settle', $employee), [
            'settlement_date' => '2026-12-05', 'notes' => 'انتهاء عقد',
        ]);

        $response->assertRedirect(route('hr.eosb.show', $employee));
        $settlement = EndOfServiceSettlement::first();
        $this->assertNotNull($settlement);
        $this->assertFalse($employee->fresh()->is_active);
        $this->assertNotNull($settlement->payroll_id);

        $this->get(route('hr.eosb.show', $employee))->assertOk()
            ->assertSee('تمت التسوية')
            ->assertSee(number_format($settlement->amount, 2));

        $payroll = Payroll::findOrFail($settlement->payroll_id);
        $this->get(route('hr.payrolls.show', $payroll))->assertOk()
            ->assertSee('مكافأة نهاية الخدمة')
            ->assertSee(number_format($settlement->amount, 2));
    }

    public function test_double_settlement_via_http_is_blocked(): void
    {
        $this->seed(AccountingSeeder::class);
        $employee = $this->seedEmployee('2020-01-01');

        $this->post(route('hr.eosb.settle', $employee), ['settlement_date' => '2026-12-05']);
        $this->assertSame(1, EndOfServiceSettlement::count());

        $this->post(route('hr.eosb.settle', $employee), ['settlement_date' => '2026-12-06']);
        $this->assertSame(1, EndOfServiceSettlement::count());
        $this->assertSame(1, JournalEntry::where('reference_type', 'eosb_settlement')->count());
    }

    public function test_warehouse_user_cannot_access_hr_finance(): void
    {
        $this->seed(AccountingSeeder::class);
        $employee = $this->seedEmployee();
        $warehouse = \App\Models\User::where('email', 'warehouse@baraaapps.com')->first();
        $this->actingAs($warehouse);

        $this->get(route('hr.advances'))->assertForbidden();
        $this->get(route('hr.deductions'))->assertForbidden();
        $this->get(route('hr.eosb.show', $employee))->assertForbidden();

        $this->post(route('hr.advances.store'), [
            'employee_id' => $employee->id, 'date' => '2026-11-15',
            'amount' => 6000, 'monthly_repayment' => 1000, 'payment_method' => 'cash',
        ])->assertForbidden();
        $this->assertSame(0, SalaryAdvance::count());

        $this->post(route('hr.eosb.settle', $employee), ['settlement_date' => '2026-12-05'])->assertForbidden();
        $this->assertSame(0, EndOfServiceSettlement::count());
    }

    public function test_accountant_can_read_but_not_write(): void
    {
        $employee = $this->seedEmployee();
        $accountant = \App\Models\User::where('email', 'accountant@baraaapps.com')->first();
        $this->actingAs($accountant);

        $this->get(route('hr.advances'))->assertOk();
        $this->get(route('hr.eosb.show', $employee))->assertOk();

        $this->post(route('hr.advances.store'), [
            'employee_id' => $employee->id, 'date' => '2026-11-15',
            'amount' => 6000, 'monthly_repayment' => 1000, 'payment_method' => 'cash',
        ])->assertForbidden();
        $this->assertSame(0, SalaryAdvance::count());
    }
}
