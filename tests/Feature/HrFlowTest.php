<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Employee;
use App\Models\Payroll;
use App\Services\JournalService;
use App\Services\PayrollService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HrFlowTest extends TestCase
{
    use RefreshDatabase;

    private function seedEmployees(): void
    {
        $dept = Department::create(['name' => 'المبيعات']);

        Employee::create([
            'employee_no' => 'EMP-001', 'name' => 'أحمد محمد العتيبي', 'nationality' => 'saudi',
            'department_id' => $dept->id, 'job_title' => 'مدير المبيعات',
            'basic_salary' => 9000, 'allowances' => 1500,
        ]);
        Employee::create([
            'employee_no' => 'EMP-002', 'name' => 'جون سميث', 'nationality' => 'non_saudi',
            'department_id' => $dept->id, 'job_title' => 'مندوب مبيعات',
            'basic_salary' => 5000, 'allowances' => 1000,
        ]);
    }

    public function test_employees_page_returns_200(): void
    {
        $this->seedEmployees();

        $response = $this->get(route('hr.employees'));

        $response->assertOk();
        $response->assertSee('أحمد محمد العتيبي');
        $response->assertSee('جون سميث');
    }

    public function test_generate_payroll_for_month_creates_drafts(): void
    {
        $this->seedEmployees();

        $response = $this->post(route('hr.payrolls.generate'), ['month' => '2026-11']);

        $response->assertRedirect(route('hr.payrolls', ['month' => '2026-11']));
        $this->assertSame(2, Payroll::where('month', '2026-11')->count());
        $this->assertSame(2, Payroll::where('month', '2026-11')->where('status', 'draft')->count());

        $saudi = Payroll::where('month', '2026-11')->whereHas('employee', fn ($q) => $q->where('nationality', 'saudi'))->first();
        $this->assertSame(10500.00, (float) $saudi->gross);
        $this->assertSame(9450.00, (float) $saudi->net);

        // Regenerating the same month must not duplicate rows (unique employee+month).
        $this->post(route('hr.payrolls.generate'), ['month' => '2026-11']);
        $this->assertSame(2, Payroll::where('month', '2026-11')->count());

        $this->get(route('hr.payrolls', ['month' => '2026-11']))->assertOk()->assertSee('2026-11');
    }

    public function test_pay_posts_balanced_journal(): void
    {
        // PENDING INTEGRATION: JournalService is built in parallel by the
        // Accounting worker. If it is not present yet, this test is skipped
        // and must be re-run by the coordinator once Accounting lands.
        if (! class_exists(JournalService::class) || ! class_exists(\App\Models\Account::class)) {
            $this->markTestSkipped('JournalService / Account not yet available — pending Accounting module integration.');
        }

        $this->seedEmployees();

        foreach (['5020' => 'الرواتب والأجور', '1010' => 'الصندوق', '2030' => 'مستحقات الموظفين'] as $code => $name) {
            \App\Models\Account::create([
                'code' => $code,
                'name' => $name,
                'type' => $code === '2030' ? 'liability' : ($code === '5020' ? 'expense' : 'asset'),
            ]);
        }

        $payroll = app(PayrollService::class)->compute(Employee::first(), '2026-11');
        // Saudi 9000+1500: gross 10500, gosi employee 1050, employer 1260, net 9450.

        $response = $this->post(route('hr.payrolls.pay', $payroll));

        $response->assertRedirect(route('hr.payrolls.show', $payroll));
        $this->assertSame('paid', $payroll->fresh()->status);

        $entry = \App\Models\JournalEntry::where('reference_type', 'payroll')
            ->where('reference_id', $payroll->id)
            ->first();
        $this->assertNotNull($entry, 'pay() must create a journal entry');
        $this->assertSame($entry->totalDebit(), $entry->totalCredit());
        // Balanced entry: Dr 5020 (gross 10500 + employer GOSI 1260 = 11760)
        // = Cr 1010 net 9450 + Cr 2030 total GOSI 2310.
        $this->assertSame(11760.00, (float) $entry->totalDebit());

        $lines = $entry->lines()->with('account')->get();
        $debitByCode = $lines->groupBy(fn ($l) => $l->account->code)->map(fn ($g) => round($g->sum('debit'), 2));
        $creditByCode = $lines->groupBy(fn ($l) => $l->account->code)->map(fn ($g) => round($g->sum('credit'), 2));
        $this->assertSame(11760.00, (float) $debitByCode['5020']);  // Dr salaries + employer GOSI
        $this->assertSame(9450.00, (float) $creditByCode['1010']);  // Cr cash (net)
        $this->assertSame(2310.00, (float) $creditByCode['2030']);  // Cr GOSI payable (1050+1260)
    }

    public function test_attendance_page_and_marking(): void
    {
        $this->seedEmployees();

        $this->get(route('hr.attendance', ['date' => '2026-12-05']))->assertOk();

        $response = $this->post(route('hr.attendance.store'), [
            'date' => '2026-12-05',
            'status' => [1 => 'present', 2 => 'late'],
            'check_in' => [1 => '08:00', 2 => '09:15'],
            'check_out' => [1 => '17:00', 2 => '17:00'],
        ]);

        $response->assertRedirect(route('hr.attendance', ['date' => '2026-12-05']));
        $this->assertSame(2, \App\Models\Attendance::where('date', '2026-12-05')->count());
        $this->assertSame('late', \App\Models\Attendance::where('employee_id', 2)->first()->status);
    }

    public function test_leave_approve_reject_flow(): void
    {
        $this->seedEmployees();

        $this->post(route('hr.leaves.store'), [
            'employee_id' => 1,
            'type' => 'annual',
            'start_date' => '2026-12-20',
            'end_date' => '2026-12-24',
            'reason' => 'إجازة سنوية',
        ])->assertRedirect(route('hr.leaves'));

        $leave = \App\Models\Leave::first();
        $this->assertSame(5, $leave->days);
        $this->assertSame('pending', $leave->status);

        $this->post(route('hr.leaves.approve', $leave))->assertRedirect(route('hr.leaves'));
        $this->assertSame('approved', $leave->fresh()->status);
    }
}
