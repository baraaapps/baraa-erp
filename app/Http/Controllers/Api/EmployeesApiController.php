<?php

namespace App\Http\Controllers\Api;

use App\Models\Employee;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * موظفون API (v1.9) — قراءة فقط تحت `hr.view`.
 */
class EmployeesApiController extends ApiController
{
    public function index(Request $request): JsonResponse
    {
        $query = Employee::with('department')->withCount('payrolls');

        if ($q = $request->query('q')) {
            $query->where(function ($w) use ($q) {
                $w->where('name', 'like', '%'.$q.'%')
                    ->orWhere('employee_no', 'like', '%'.$q.'%')
                    ->orWhere('job_title', 'like', '%'.$q.'%');
            });
        }

        if ($request->query('department_id') !== null) {
            $query->where('department_id', (int) $request->query('department_id'));
        }

        if ($request->query('nationality') !== null) {
            $query->where('nationality', $request->query('nationality'));
        }

        if ($request->query('is_active') !== null) {
            $query->where('is_active', $request->boolean('is_active'));
        }

        return $this->paginated(
            $query->orderBy('name')->paginate($this->perPage($request)),
            fn (Employee $e) => $this->resource($e),
        );
    }

    public function show(Employee $employee): JsonResponse
    {
        $employee->load('department')->loadCount('payrolls');

        return $this->ok($this->resource($employee, true));
    }

    public static function resource(Employee $employee, bool $detailed = false): array
    {
        $gross = round((float) $employee->basic_salary + (float) $employee->allowances, 2);

        $data = [
            'id' => $employee->id,
            'employee_no' => $employee->employee_no,
            'name' => $employee->name,
            'nationality' => $employee->nationality,
            'nationality_label' => $employee->nationality === 'saudi' ? 'سعودي' : 'غير سعودي',
            'department_id' => $employee->department_id,
            'department_name' => $employee->department?->name,
            'job_title' => $employee->job_title,
            'basic_salary' => (float) $employee->basic_salary,
            'allowances' => (float) $employee->allowances,
            'gross_salary' => $gross,
            'hire_date' => $employee->hire_date?->format('Y-m-d'),
            'is_active' => (bool) $employee->is_active,
            'payrolls_count' => $employee->payrolls_count ?? $employee->payrolls()->count(),
            'created_at' => $employee->created_at?->toIso8601String(),
            'updated_at' => $employee->updated_at?->toIso8601String(),
        ];

        if ($detailed) {
            $data['outstanding_advance_balance'] = $employee->outstandingAdvanceBalance();
        }

        return $data;
    }
}
