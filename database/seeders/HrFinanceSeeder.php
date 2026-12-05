<?php

namespace Database\Seeders;

use App\Models\Employee;
use App\Services\HrFinanceService;
use Illuminate\Database\Seeder;

class HrFinanceSeeder extends Seeder
{
    public function run(): void
    {
        if (\App\Models\SalaryAdvance::count() > 0) {
            return;
        }

        $service = app(HrFinanceService::class);

        $ahmed = Employee::where('employee_no', 'EMP-001')->first();
        $mohammed = Employee::where('employee_no', 'EMP-003')->first();
        $khaled = Employee::where('employee_no', 'EMP-004')->first();

        if ($ahmed) {
            // سلفة 6,000 تُسترد 1,000 شهرياً (نقداً).
            $service->createAdvance($ahmed, [
                'date' => '2026-11-15',
                'amount' => 6000,
                'monthly_repayment' => 1000,
                'payment_method' => 'cash',
                'reason' => 'سلفة شخصية',
            ]);
        }

        if ($mohammed) {
            // خصم لمرة واحدة: تلفيات معدات 500.
            $service->createDeduction($mohammed, [
                'type' => 'one_off',
                'reason' => 'تلفيات معدات مستودع',
                'monthly_amount' => 500,
                'start_date' => '2026-11-20',
            ]);
        }

        if ($khaled) {
            // خصم متكرر: قرض 300 شهرياً حتى 1,800.
            $service->createDeduction($khaled, [
                'type' => 'recurring',
                'reason' => 'قسط قرض شخصي',
                'monthly_amount' => 300,
                'total_amount' => 1800,
                'start_date' => '2026-11-01',
            ]);
        }
    }
}
