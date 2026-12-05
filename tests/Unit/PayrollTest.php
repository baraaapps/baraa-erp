<?php

namespace Tests\Unit;

use App\Models\Department;
use App\Models\Employee;
use App\Services\PayrollService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PayrollTest extends TestCase
{
    use RefreshDatabase;

    private PayrollService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = app(PayrollService::class);
    }

    private function makeEmployee(string $nationality, float $basic, float $allowances): Employee
    {
        $department = Department::create(['name' => 'المبيعات']);

        return Employee::create([
            'employee_no' => 'EMP-' . $nationality . '-' . (int) $basic,
            'name' => 'موظف اختبار',
            'nationality' => $nationality,
            'department_id' => $department->id,
            'job_title' => 'مندوب',
            'basic_salary' => $basic,
            'allowances' => $allowances,
        ]);
    }

    public function test_saudi_gosi_is_10_percent_employee_and_12_percent_employer(): void
    {
        $employee = $this->makeEmployee('saudi', 9000, 1500);

        $payroll = $this->service->compute($employee, '2026-11');

        $this->assertSame(10500.00, (float) $payroll->gross);
        $this->assertSame(1050.00, (float) $payroll->gosi_employee); // 10% of 10500
        $this->assertSame(1260.00, (float) $payroll->gosi_employer); // 12% of 10500
        $this->assertSame(9450.00, (float) $payroll->net);
        $this->assertSame('draft', $payroll->status);
    }

    public function test_non_saudi_gosi_is_0_employee_and_2_percent_employer(): void
    {
        $employee = $this->makeEmployee('non_saudi', 5000, 1000);

        $payroll = $this->service->compute($employee, '2026-11');

        $this->assertSame(6000.00, (float) $payroll->gross);
        $this->assertSame(0.00, (float) $payroll->gosi_employee);
        $this->assertSame(120.00, (float) $payroll->gosi_employer); // 2% of 6000
        $this->assertSame(6000.00, (float) $payroll->net); // net = gross - 0
        $this->assertSame('draft', $payroll->status);
    }

    public function test_compute_rounds_to_two_decimals(): void
    {
        $employee = $this->makeEmployee('saudi', 3333.33, 111.11);

        $payroll = $this->service->compute($employee, '2026-11');

        // gross = 3444.44; employee 10% = 344.44; employer 12% = 413.33; net = 3100.00
        $this->assertSame(3444.44, (float) $payroll->gross);
        $this->assertSame(344.44, (float) $payroll->gosi_employee);
        $this->assertSame(413.33, (float) $payroll->gosi_employer);
        $this->assertSame(3100.00, (float) $payroll->net);
    }

    public function test_compute_creates_or_updates_draft_but_never_touches_paid(): void
    {
        $employee = $this->makeEmployee('saudi', 6000, 1200);

        $first = $this->service->compute($employee, '2026-11');
        $this->assertSame(7200.00, (float) $first->gross);

        // Recompute with changed salary -> draft is updated, same row.
        $employee->update(['basic_salary' => 7000]);
        $second = $this->service->compute($employee, '2026-11');
        $this->assertSame($first->id, $second->id);
        $this->assertSame(8200.00, (float) $second->gross);

        // Once paid, recompute must not change amounts.
        $second->update(['status' => 'paid']);
        $employee->update(['basic_salary' => 9999]);
        $third = $this->service->compute($employee, '2026-11');
        $this->assertSame($second->id, $third->id);
        $this->assertSame(8200.00, (float) $third->gross);
        $this->assertSame('paid', $third->status);
    }
}
