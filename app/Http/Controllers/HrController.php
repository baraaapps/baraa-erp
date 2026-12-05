<?php

namespace App\Http\Controllers;

use App\Models\Attendance;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Leave;
use App\Models\Payroll;
use App\Services\PayrollService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class HrController extends Controller
{
    public function __construct(private readonly PayrollService $payrollService)
    {
    }

    // ---------- Employees ----------

    public function employees(): View
    {
        $employees = Employee::with('department')->orderBy('employee_no')->get();

        return view('hr.employees', compact('employees'));
    }

    public function createEmployee(): View
    {
        $departments = Department::orderBy('name')->get();

        return view('hr.employee_form', compact('departments'));
    }

    public function storeEmployee(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'nationality' => 'required|in:saudi,non_saudi',
            'department_id' => 'required|exists:departments,id',
            'job_title' => 'nullable|string|max:255',
            'basic_salary' => 'required|numeric|min:0',
            'allowances' => 'nullable|numeric|min:0',
            'hire_date' => 'nullable|date',
        ]);

        $data['allowances'] = $data['allowances'] ?? 0;
        $data['employee_no'] = 'EMP-' . str_pad(Employee::count() + 1, 3, '0', STR_PAD_LEFT);

        $employee = Employee::create($data);

        return redirect()->route('hr.employees.show', $employee)
            ->with('success', 'تمت إضافة الموظف ' . $employee->name . ' بنجاح.');
    }

    public function showEmployee(Employee $employee): View
    {
        $employee->load(['department', 'attendances', 'leaves', 'payrolls', 'advances', 'deductions', 'eosbSettlement']);

        $attendanceSummary = [
            'present' => $employee->attendances->where('status', 'present')->count(),
            'late' => $employee->attendances->where('status', 'late')->count(),
            'absent' => $employee->attendances->where('status', 'absent')->count(),
            'leave' => $employee->attendances->where('status', 'leave')->count(),
        ];

        $eosbPreview = null;
        if (! $employee->eosbSettlement) {
            try {
                $eosbPreview = app(\App\Services\HrFinanceService::class)->calculateEosb($employee, Carbon::today());
            } catch (\InvalidArgumentException) {
                $eosbPreview = null;
            }
        }

        return view('hr.employee_show', compact('employee', 'attendanceSummary', 'eosbPreview'));
    }

    // ---------- Attendance ----------

    public function attendance(Request $request): View
    {
        $date = $request->query('date', now()->format('Y-m-d'));
        $date = Carbon::parse($date)->format('Y-m-d');

        $employees = Employee::where('is_active', true)->orderBy('employee_no')->get();
        $records = Attendance::where('date', $date)->get()->keyBy('employee_id');

        return view('hr.attendance', compact('employees', 'records', 'date'));
    }

    public function storeAttendance(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'date' => 'required|date',
            'status' => 'required|array',
            'status.*' => 'required|in:present,absent,late,leave',
            'check_in' => 'nullable|array',
            'check_in.*' => 'nullable|date_format:H:i',
            'check_out' => 'nullable|array',
            'check_out.*' => 'nullable|date_format:H:i',
            'notes' => 'nullable|array',
            'notes.*' => 'nullable|string|max:255',
        ]);

        foreach ($data['status'] as $employeeId => $status) {
            Attendance::updateOrCreate(
                ['employee_id' => $employeeId, 'date' => $data['date']],
                [
                    'status' => $status,
                    'check_in' => $data['check_in'][$employeeId] ?? null,
                    'check_out' => $data['check_out'][$employeeId] ?? null,
                    'notes' => $data['notes'][$employeeId] ?? null,
                ]
            );
        }

        return redirect()->route('hr.attendance', ['date' => $data['date']])
            ->with('success', 'تم تسجيل الحضور لتاريخ ' . $data['date'] . ' بنجاح.');
    }

    // ---------- Leaves ----------

    public function leaves(): View
    {
        $leaves = Leave::with('employee')->latest()->get();

        return view('hr.leaves', compact('leaves'));
    }

    public function createLeave(): View
    {
        $employees = Employee::where('is_active', true)->orderBy('name')->get();

        return view('hr.leave_form', compact('employees'));
    }

    public function storeLeave(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'employee_id' => 'required|exists:employees,id',
            'type' => 'required|in:annual,sick,emergency,unpaid',
            'start_date' => 'required|date',
            'end_date' => 'required|date|after_or_equal:start_date',
            'reason' => 'nullable|string|max:500',
        ]);

        $data['days'] = Carbon::parse($data['start_date'])->diffInDays(Carbon::parse($data['end_date'])) + 1;

        Leave::create($data);

        return redirect()->route('hr.leaves')->with('success', 'تم تسجيل طلب الإجازة بنجاح.');
    }

    public function approveLeave(Leave $leave): RedirectResponse
    {
        $leave->status = 'approved';
        $leave->save();

        return redirect()->route('hr.leaves')->with('success', 'تمت الموافقة على الإجازة.');
    }

    public function rejectLeave(Leave $leave): RedirectResponse
    {
        $leave->status = 'rejected';
        $leave->save();

        return redirect()->route('hr.leaves')->with('success', 'تم رفض الإجازة.');
    }

    // ---------- Payrolls ----------

    public function payrolls(Request $request): View
    {
        $month = $request->query('month');
        $query = Payroll::with('employee')->orderBy('month', 'desc')->orderBy('employee_id');

        if ($month) {
            $query->where('month', $month);
        }

        $payrolls = $query->get();
        $months = Payroll::select('month')->distinct()->orderBy('month', 'desc')->pluck('month');
        $totals = [
            'gross' => round($payrolls->sum('gross'), 2),
            'gosi_employee' => round($payrolls->sum('gosi_employee'), 2),
            'gosi_employer' => round($payrolls->sum('gosi_employer'), 2),
            'advance_repayment' => round($payrolls->sum('advance_repayment'), 2),
            'deductions_total' => round($payrolls->sum('deductions_total'), 2),
            'eosb_amount' => round($payrolls->sum('eosb_amount'), 2),
            'net' => round($payrolls->sum('net'), 2),
        ];

        return view('hr.payrolls', compact('payrolls', 'months', 'month', 'totals'));
    }

    public function generatePayrolls(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'month' => 'required|regex:/^\d{4}-\d{2}$/',
        ]);

        $count = 0;
        foreach (Employee::where('is_active', true)->get() as $employee) {
            $this->payrollService->compute($employee, $data['month']);
            $count++;
        }

        return redirect()->route('hr.payrolls', ['month' => $data['month']])
            ->with('success', 'تم توليد مسيرات الرواتب لشهر ' . $data['month'] . ' (' . $count . ' موظف).');
    }

    public function showPayroll(Payroll $payroll): View
    {
        $payroll->load(['employee.department', 'advanceRepayments.advance', 'deductionItems.deduction', 'eosbSettlement']);

        return view('hr.payroll_show', compact('payroll'));
    }

    public function payPayroll(Payroll $payroll): RedirectResponse
    {
        $this->payrollService->pay($payroll);

        return redirect()->route('hr.payrolls.show', $payroll)
            ->with('success', 'تم صرف راتب ' . $payroll->employee->name . ' لشهر ' . $payroll->month . ' وتسجيل القيد المحاسبي.');
    }
}
