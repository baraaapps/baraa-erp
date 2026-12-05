<?php

namespace Tests\Unit;

use App\Models\Account;
use App\Models\Department;
use App\Models\Employee;
use App\Models\JournalEntry;
use App\Models\Payroll;
use App\Services\HrFinanceService;
use App\Services\JournalService;
use App\Services\PayrollService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HrFinanceTest extends TestCase
{
    use RefreshDatabase;

    private function seedAccounts(): void
    {
        foreach ([
            '1010' => ['الصندوق', 'asset'],
            '1020' => ['البنك', 'asset'],
            '1070' => ['سلف الموظفين', 'asset'],
            '2030' => ['مستحقات الموظفين', 'liability'],
            '2040' => ['مستحقات نهاية الخدمة', 'liability'],
            '4020' => ['إيرادات أخرى', 'revenue'],
            '5020' => ['الرواتب والأجور', 'expense'],
            '5060' => ['مصروف مكافأة نهاية الخدمة', 'expense'],
        ] as $code => [$name, $type]) {
            Account::create(['code' => $code, 'name' => $name, 'type' => $type]);
        }
    }

    private function employee(string $hire = '2020-01-01'): Employee
    {
        $dept = Department::create(['name' => 'المبيعات']);

        return Employee::create([
            'employee_no' => 'EMP-001', 'name' => 'أحمد محمد العتيبي', 'nationality' => 'saudi',
            'department_id' => $dept->id, 'job_title' => 'مدير المبيعات',
            'basic_salary' => 9000, 'allowances' => 1500, 'hire_date' => $hire,
            'is_active' => true,
        ]);
    }

    private function linesByCode(JournalEntry $entry): array
    {
        $debit = [];
        $credit = [];
        foreach ($entry->lines()->with('account')->get() as $line) {
            $code = $line->account->code;
            $debit[$code] = round(($debit[$code] ?? 0) + (float) $line->debit, 2);
            $credit[$code] = round(($credit[$code] ?? 0) + (float) $line->credit, 2);
        }

        return [$debit, $credit];
    }

    public function test_advance_posts_balanced_journal_and_shows_outstanding(): void
    {
        $this->seedAccounts();
        $employee = $this->employee();

        $advance = app(HrFinanceService::class)->createAdvance($employee, [
            'date' => '2026-11-15', 'amount' => 6000, 'monthly_repayment' => 1000,
            'payment_method' => 'cash', 'reason' => 'سلفة شخصية',
        ]);

        $this->assertSame('active', $advance->status);
        $this->assertSame(6000.00, $advance->outstandingBalance());
        $this->assertSame(0.00, $advance->repaidAmount());

        $entry = JournalEntry::findOrFail($advance->journal_entry_id);
        $this->assertSame($entry->totalDebit(), $entry->totalCredit());
        [$debit, $credit] = $this->linesByCode($entry);
        $this->assertSame(6000.00, $debit['1070']);
        $this->assertSame(6000.00, $credit['1010']);
        // رصيد حساب السلف في الدفتر يطابق الرصيد المستحق.
        $this->assertSame(6000.00, app(JournalService::class)->accountBalance('1070'));
    }

    public function test_advance_repayment_schedule_reduces_balance_over_payroll_runs(): void
    {
        $this->seedAccounts();
        $employee = $this->employee();

        $advance = app(HrFinanceService::class)->createAdvance($employee, [
            'date' => '2026-11-15', 'amount' => 6000, 'monthly_repayment' => 1000,
            'payment_method' => 'bank', 'reason' => 'سلفة شخصية',
        ]);

        $payrollService = app(PayrollService::class);

        // الشهر الأول: إجمالي 10500 − تأمينات 1050 − قسط 1000 = 8450.
        $nov = $payrollService->compute($employee, '2026-11');
        $this->assertSame(1000.00, (float) $nov->advance_repayment);
        $this->assertSame(8450.00, (float) $nov->net);
        $payrollService->pay($nov);
        $this->assertSame(5000.00, $advance->fresh()->outstandingBalance());
        $this->assertSame('active', $advance->fresh()->status);

        // قيد الصرف يرحّل دائن 1070 بقيمة القسط.
        $entry = JournalEntry::where('reference_type', 'payroll')->where('reference_id', $nov->id)->first();
        $this->assertNotNull($entry);
        $this->assertSame($entry->totalDebit(), $entry->totalCredit());
        [, $credit] = $this->linesByCode($entry);
        $this->assertSame(1000.00, $credit['1070']);
        $this->assertSame(8450.00, $credit['1010']);

        // الشهر الثاني: قسط آخر 1000 → المتبقي 4000.
        $dec = $payrollService->compute($employee, '2026-12');
        $this->assertSame(1000.00, (float) $dec->advance_repayment);
        $payrollService->pay($dec);
        $this->assertSame(4000.00, $advance->fresh()->outstandingBalance());
    }

    public function test_advance_fully_repaid_marks_status_repaid(): void
    {
        $this->seedAccounts();
        $employee = $this->employee();

        $advance = app(HrFinanceService::class)->createAdvance($employee, [
            'date' => '2026-11-01', 'amount' => 2000, 'monthly_repayment' => 1000,
            'payment_method' => 'cash',
        ]);

        $payrollService = app(PayrollService::class);
        $payrollService->pay($payrollService->compute($employee, '2026-11'));
        $this->assertSame('active', $advance->fresh()->status);
        $payrollService->pay($payrollService->compute($employee, '2026-12'));
        $this->assertSame(0.00, $advance->fresh()->outstandingBalance());
        $this->assertSame('repaid', $advance->fresh()->status);
    }

    public function test_advance_repayment_never_makes_net_negative(): void
    {
        $this->seedAccounts();
        $employee = $this->employee();

        app(HrFinanceService::class)->createAdvance($employee, [
            'date' => '2026-11-01', 'amount' => 20000, 'monthly_repayment' => 20000,
            'payment_method' => 'cash',
        ]);

        // الصافي قبل الخصومات 9450 — القسط يُقصَّر إليه ولا يصبح الصافي سالباً.
        $payroll = app(PayrollService::class)->compute($employee, '2026-11');
        $this->assertSame(9450.00, (float) $payroll->advance_repayment);
        $this->assertSame(0.00, (float) $payroll->net);
    }

    public function test_invalid_advance_is_rejected(): void
    {
        $this->seedAccounts();
        $employee = $this->employee();
        $service = app(HrFinanceService::class);

        $this->expectException(\InvalidArgumentException::class);
        $service->createAdvance($employee, [
            'date' => '2026-11-01', 'amount' => 1000, 'monthly_repayment' => 1500,
            'payment_method' => 'cash',
        ]);
    }

    public function test_one_off_deduction_reduces_net_and_posts_correctly(): void
    {
        $this->seedAccounts();
        $employee = $this->employee();

        $deduction = app(HrFinanceService::class)->createDeduction($employee, [
            'type' => 'one_off', 'reason' => 'تلفيات معدات',
            'monthly_amount' => 500, 'start_date' => '2026-11-20',
        ]);
        $this->assertSame(500.00, (float) $deduction->total_amount);

        $payroll = app(PayrollService::class)->compute($employee, '2026-11');
        // 10500 − 1050 − 500 = 8950.
        $this->assertSame(500.00, (float) $payroll->deductions_total);
        $this->assertSame(8950.00, (float) $payroll->net);

        app(PayrollService::class)->pay($payroll);
        $entry = JournalEntry::where('reference_type', 'payroll')->where('reference_id', $payroll->id)->first();
        $this->assertNotNull($entry);
        $this->assertSame($entry->totalDebit(), $entry->totalCredit());
        $this->assertSame(11760.00, (float) $entry->totalDebit());
        [$debit, $credit] = $this->linesByCode($entry);
        $this->assertSame(11760.00, $debit['5020']);
        $this->assertSame(8950.00, $credit['1010']);
        $this->assertSame(2310.00, $credit['2030']);
        $this->assertSame(500.00, $credit['4020']);
        $this->assertSame('completed', $deduction->fresh()->status);
    }

    public function test_recurring_deduction_runs_until_cap_then_completes(): void
    {
        $this->seedAccounts();
        $employee = $this->employee();
        $service = app(HrFinanceService::class);

        $deduction = $service->createDeduction($employee, [
            'type' => 'recurring', 'reason' => 'قسط قرض',
            'monthly_amount' => 300, 'total_amount' => 600, 'start_date' => '2026-11-01',
        ]);

        $payrollService = app(PayrollService::class);
        $payrollService->pay($payrollService->compute($employee, '2026-11'));
        $this->assertSame(300.00, $deduction->fresh()->recoveredAmount());
        $this->assertSame('active', $deduction->fresh()->status);

        $payrollService->pay($payrollService->compute($employee, '2026-12'));
        $this->assertSame(600.00, $deduction->fresh()->recoveredAmount());
        $this->assertSame('completed', $deduction->fresh()->status);

        // الشهر الثالث: لا خصم بعد الاكتمال.
        $jan = $payrollService->compute($employee, '2027-01');
        $this->assertSame(0.00, (float) $jan->deductions_total);
        $this->assertSame(9450.00, (float) $jan->net);
    }

    public function test_settlement_posts_journal_claims_payroll_and_terminates_employee(): void
    {
        $this->seedAccounts();
        $employee = $this->employee('2020-01-01');
        $service = app(HrFinanceService::class);

        $settlement = $service->settle($employee, '2026-12-05', 'انتهاء عقد');

        $calc = $service->calculateEosb($employee->fresh(), Carbon::parse('2026-12-05'));
        $this->assertSame($calc['amount'], (float) $settlement->amount);
        $this->assertFalse($employee->fresh()->is_active);

        $entry = JournalEntry::findOrFail($settlement->journal_entry_id);
        $this->assertSame($entry->totalDebit(), $entry->totalCredit());
        [$debit, $credit] = $this->linesByCode($entry);
        $this->assertSame($calc['amount'], $debit['5060']);
        $this->assertSame($calc['amount'], $credit['2040']);

        // المكافأة مضمومة لمسيرة شهر التسوية.
        $this->assertNotNull($settlement->fresh()->payroll_id);
        $payroll = Payroll::findOrFail($settlement->fresh()->payroll_id);
        $this->assertSame('2026-12', $payroll->month);
        $this->assertSame($calc['amount'], (float) $payroll->eosb_amount);
        $this->assertSame(round(10500 - 1050 + $calc['amount'], 2), (float) $payroll->net);

        // صرف المسيرة يُصفّي مستحق نهاية الخدمة (مدين 2040) ويبقى القيد متوازناً.
        app(PayrollService::class)->pay($payroll);
        $payEntry = JournalEntry::where('reference_type', 'payroll')->where('reference_id', $payroll->id)->first();
        $this->assertNotNull($payEntry);
        $this->assertSame($payEntry->totalDebit(), $payEntry->totalCredit());
        [$payDebit] = $this->linesByCode($payEntry);
        $this->assertSame($calc['amount'], $payDebit['2040']);
        $this->assertSame(0.00, app(JournalService::class)->accountBalance('2040'));
    }

    public function test_settlement_blocks_double_settlement(): void
    {
        $this->seedAccounts();
        $employee = $this->employee('2020-01-01');
        $service = app(HrFinanceService::class);

        $service->settle($employee, '2026-12-05');

        $this->expectException(\InvalidArgumentException::class);
        $service->settle($employee, '2026-12-06');
    }

    public function test_settlement_when_month_payroll_already_paid_leaves_payable(): void
    {
        $this->seedAccounts();
        $employee = $this->employee('2020-01-01');
        $service = app(HrFinanceService::class);
        $payrollService = app(PayrollService::class);

        $payrollService->pay($payrollService->compute($employee, '2026-12'));

        $settlement = $service->settle($employee, '2026-12-05');
        $this->assertNull($settlement->fresh()->payroll_id);
        $this->assertSame((float) $settlement->amount, app(JournalService::class)->accountBalance('2040'));
    }
}
