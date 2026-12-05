<?php

namespace Database\Seeders;

use App\Models\Attendance;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Leave;
use App\Services\PayrollService;
use Carbon\Carbon;
use Illuminate\Database\Seeder;

class HrSeeder extends Seeder
{
    public function run(): void
    {
        // ---------- الأقسام ----------
        $departments = [];
        foreach (['الإدارة', 'المبيعات', 'المستودع', 'المحاسبة'] as $name) {
            $departments[$name] = Department::firstOrCreate(['name' => $name]);
        }

        // ---------- الموظفون (6) — حسب المواصفات ----------
        $employeesData = [
            ['name' => 'أحمد محمد العتيبي', 'nationality' => 'saudi', 'department' => 'المبيعات', 'job_title' => 'مدير المبيعات', 'basic_salary' => 9000, 'allowances' => 1500],
            ['name' => 'سارة عبدالله القحطاني', 'nationality' => 'saudi', 'department' => 'المحاسبة', 'job_title' => 'محاسبة', 'basic_salary' => 7500, 'allowances' => 800],
            ['name' => 'محمد علي الشمري', 'nationality' => 'saudi', 'department' => 'المستودع', 'job_title' => 'أمين مستودع', 'basic_salary' => 5500, 'allowances' => 500],
            ['name' => 'خالد حسن الغامدي', 'nationality' => 'saudi', 'department' => 'المبيعات', 'job_title' => 'مندوب مبيعات', 'basic_salary' => 6000, 'allowances' => 1200],
            ['name' => 'جون سميث', 'nationality' => 'non_saudi', 'department' => 'المبيعات', 'job_title' => 'مندوب مبيعات', 'basic_salary' => 5000, 'allowances' => 1000],
            ['name' => 'فاطمة ناصر الدوسري', 'nationality' => 'saudi', 'department' => 'الإدارة', 'job_title' => 'سكرتيرة', 'basic_salary' => 5000, 'allowances' => 600],
        ];

        $employees = [];
        foreach ($employeesData as $i => $data) {
            $employees[] = Employee::firstOrCreate(
                ['employee_no' => 'EMP-' . str_pad($i + 1, 3, '0', STR_PAD_LEFT)],
                [
                    'name' => $data['name'],
                    'nationality' => $data['nationality'],
                    'department_id' => $departments[$data['department']]->id,
                    'job_title' => $data['job_title'],
                    'basic_salary' => $data['basic_salary'],
                    'allowances' => $data['allowances'],
                    'hire_date' => Carbon::parse('2025-01-0' . ($i + 1)),
                    'is_active' => true,
                ]
            );
        }

        // ---------- الحضور: أيام العمل من الشهر الحالي حتى اليوم ----------
        $start = Carbon::now()->startOfMonth();
        $end = Carbon::now();
        $day = $start->copy();
        while ($day->lte($end)) {
            if ($day->isWeekday()) {
                foreach ($employees as $index => $employee) {
                    // حاضر غالباً؛ متأخر أو غائب أحياناً (نمط حتمي قابل للتكرار)
                    $status = 'present';
                    $checkIn = '08:0' . (($index + $day->day) % 6);
                    $checkOut = '17:00';
                    if (($day->day + $index) % 13 === 0) {
                        $status = 'absent';
                        $checkIn = null;
                        $checkOut = null;
                    } elseif (($day->day + $index) % 9 === 0) {
                        $status = 'late';
                        $checkIn = '09:15';
                    }

                    Attendance::firstOrCreate(
                        ['employee_id' => $employee->id, 'date' => $day->format('Y-m-d')],
                        ['status' => $status, 'check_in' => $checkIn, 'check_out' => $checkOut]
                    );
                }
            }
            $day->addDay();
        }

        // ---------- إجازتان ----------
        Leave::firstOrCreate(
            ['employee_id' => $employees[0]->id, 'type' => 'annual', 'start_date' => Carbon::now()->addDays(7)->format('Y-m-d')],
            [
                'end_date' => Carbon::now()->addDays(11)->format('Y-m-d'),
                'days' => 5,
                'status' => 'approved',
                'reason' => 'إجازة سنوية',
            ]
        );

        Leave::firstOrCreate(
            ['employee_id' => $employees[1]->id, 'type' => 'sick', 'start_date' => Carbon::now()->format('Y-m-d')],
            [
                'end_date' => Carbon::now()->addDay()->format('Y-m-d'),
                'days' => 2,
                'status' => 'pending',
                'reason' => 'إجازة مرضية',
            ]
        );

        // ---------- مسيرات رواتب الشهر السابق (مسودات، واحد مدفوع) ----------
        $month = Carbon::now()->subMonth()->format('Y-m');
        $payrollService = app(PayrollService::class);

        $payrolls = [];
        foreach ($employees as $employee) {
            $payrolls[] = $payrollService->compute($employee, $month);
        }

        // صرف راتب أول موظف — فقط إذا كان JournalService وحسابات الرواتب
        // (5020 / 1010 / 2030) موجودة (وحدة المحاسبة قد لا تكون جاهزة بعد).
        if (
            class_exists(\App\Services\JournalService::class)
            && class_exists(\App\Models\Account::class)
            && \App\Models\Account::whereIn('code', ['5020', '1010', '2030'])->count() === 3
        ) {
            $payrollService->pay($payrolls[0]);
        }
    }
}
