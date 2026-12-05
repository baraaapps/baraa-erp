<?php

namespace Tests\Unit;

use App\Models\Department;
use App\Models\Employee;
use App\Services\HrFinanceService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EosbTest extends TestCase
{
    use RefreshDatabase;

    private function employee(float $basic = 10000, float $allowances = 0, string $hire = '2020-01-01'): Employee
    {
        $dept = Department::create(['name' => 'الإدارة']);

        return Employee::create([
            'employee_no' => 'EMP-001', 'name' => 'موظف اختبار', 'nationality' => 'saudi',
            'department_id' => $dept->id, 'job_title' => 'محاسب',
            'basic_salary' => $basic, 'allowances' => $allowances, 'hire_date' => $hire,
        ]);
    }

    public function test_less_than_five_years_half_month_per_year(): void
    {
        // سنتان × نصف شهر = شهر كامل.
        $this->assertSame(10000.00, HrFinanceService::calculateFromYears(2, 10000));
        // 3 سنوات × نصف شهر = 1.5 شهر.
        $this->assertSame(15000.00, HrFinanceService::calculateFromYears(3, 10000));
    }

    public function test_exactly_five_years(): void
    {
        // 5 سنوات × نصف شهر = 2.5 شهر.
        $this->assertSame(25000.00, HrFinanceService::calculateFromYears(5, 10000));
    }

    public function test_more_than_five_years_full_month_after_fifth(): void
    {
        // 2.5 شهر عن أول 5 سنوات + شهر عن كل سنة بعدها.
        $this->assertSame(45000.00, HrFinanceService::calculateFromYears(7, 10000));
        $this->assertSame(55000.00, HrFinanceService::calculateFromYears(8, 10000));
    }

    public function test_fractional_year_is_prorated(): void
    {
        // سنتان ونصف × نصف شهر = 1.25 شهر.
        $this->assertSame(12500.00, HrFinanceService::calculateFromYears(2.5, 10000));
        // 7.25 سنة: 2.5 + 2.25 = 4.75 شهر × 8000.
        $this->assertSame(38000.00, HrFinanceService::calculateFromYears(7.25, 8000));
    }

    public function test_calculate_from_hire_date_uses_days_over_365(): void
    {
        $employee = $this->employee(9000, 1000, '2024-01-01');

        $calc = app(HrFinanceService::class)->calculateEosb($employee, Carbon::parse('2026-01-01'));

        // 2024 سنة كبيسة: 366 + 365 = 731 يوماً.
        $this->assertSame(731, $calc['service_days']);
        $this->assertSame(round(731 / 365, 4), $calc['service_years']);
        $this->assertSame(10000.00, $calc['last_wage']);
        // أقل من 5 سنوات: 10000 × 0.5 × 2.0027 = 10013.50.
        $this->assertSame(10013.50, $calc['amount']);
        $this->assertSame(10013.50, $calc['first_five_amount']);
        $this->assertSame(0.00, $calc['after_five_amount']);
    }

    public function test_calculate_over_five_years_from_dates(): void
    {
        $employee = $this->employee(10000, 0, '2020-01-01');

        $calc = app(HrFinanceService::class)->calculateEosb($employee, Carbon::parse('2027-01-01'));

        $days = (int) Carbon::parse('2020-01-01')->diffInDays(Carbon::parse('2027-01-01'));
        $years = round($days / 365, 4);
        $this->assertSame($days, $calc['service_days']);
        $this->assertSame(round(10000 * (2.5 + ($years - 5)), 2), $calc['amount']);
        $this->assertSame(25000.00, $calc['first_five_amount']);
        $this->assertSame(round(10000 * ($years - 5), 2), $calc['after_five_amount']);
    }

    public function test_end_before_hire_throws(): void
    {
        $employee = $this->employee(10000, 0, '2024-01-01');

        $this->expectException(\InvalidArgumentException::class);
        app(HrFinanceService::class)->calculateEosb($employee, Carbon::parse('2023-12-31'));
    }

    public function test_missing_hire_date_throws(): void
    {
        $dept = Department::create(['name' => 'الإدارة']);
        $employee = Employee::create([
            'employee_no' => 'EMP-009', 'name' => 'بدون تعيين', 'nationality' => 'saudi',
            'department_id' => $dept->id, 'basic_salary' => 5000, 'allowances' => 0,
            'hire_date' => null,
        ]);

        $this->expectException(\InvalidArgumentException::class);
        app(HrFinanceService::class)->calculateEosb($employee, Carbon::parse('2026-01-01'));
    }
}
