<?php

namespace App\Http\Controllers;

use App\Models\Deduction;
use App\Models\Employee;
use App\Models\SalaryAdvance;
use App\Services\HrFinanceService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use InvalidArgumentException;

class HrFinanceController extends Controller
{
    public function __construct(private readonly HrFinanceService $hrFinance)
    {
    }

    // ---------- السلف ----------

    public function advances(): View
    {
        $advances = SalaryAdvance::with('employee')->latest('date')->get();

        $totals = [
            'total' => round($advances->sum('amount'), 2),
            'outstanding' => round($advances->where('status', 'active')->sum(fn (SalaryAdvance $a) => $a->outstandingBalance()), 2),
            'active' => $advances->where('status', 'active')->count(),
        ];

        return view('hr.advances', compact('advances', 'totals'));
    }

    public function createAdvance(): View
    {
        $employees = Employee::where('is_active', true)->orderBy('name')->get();

        return view('hr.advance_form', compact('employees'));
    }

    public function storeAdvance(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'employee_id' => 'required|exists:employees,id',
            'date' => 'required|date',
            'amount' => 'required|numeric|min:0.01',
            'monthly_repayment' => 'required|numeric|min:0.01',
            'payment_method' => 'required|in:cash,bank',
            'reason' => 'nullable|string|max:500',
        ]);

        try {
            $advance = $this->hrFinance->createAdvance(Employee::findOrFail($data['employee_id']), $data);
        } catch (InvalidArgumentException $e) {
            return back()->withInput()->withErrors(['amount' => $e->getMessage()]);
        }

        return redirect()->route('hr.advances.show', $advance)
            ->with('success', 'تم صرف السلفة وتسجيل القيد المحاسبي (مدين 1070 / دائن ' . ($advance->payment_method === 'bank' ? '1020' : '1010') . ').');
    }

    public function showAdvance(SalaryAdvance $advance): View
    {
        $advance->load(['employee', 'repayments.payroll', 'journalEntry']);

        return view('hr.advance_show', compact('advance'));
    }

    public function cancelAdvance(SalaryAdvance $advance): RedirectResponse
    {
        try {
            $this->hrFinance->cancelAdvance($advance);
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['advance' => $e->getMessage()]);
        }

        return redirect()->route('hr.advances')->with('success', 'تم إلغاء السلفة.');
    }

    // ---------- الخصومات ----------

    public function deductions(): View
    {
        $deductions = Deduction::with('employee')->latest()->get();

        $totals = [
            'active' => $deductions->where('status', 'active')->count(),
            'recovered' => round($deductions->sum(fn (Deduction $d) => $d->recoveredAmount()), 2),
            'remaining' => round($deductions->where('status', 'active')->sum(function (Deduction $d) {
                return $d->remainingToRecover() ?? 0;
            }), 2),
        ];

        return view('hr.deductions', compact('deductions', 'totals'));
    }

    public function createDeduction(): View
    {
        $employees = Employee::where('is_active', true)->orderBy('name')->get();

        return view('hr.deduction_form', compact('employees'));
    }

    public function storeDeduction(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'employee_id' => 'required|exists:employees,id',
            'type' => 'required|in:one_off,recurring',
            'reason' => 'required|string|max:500',
            'monthly_amount' => 'required|numeric|min:0.01',
            'total_amount' => 'nullable|numeric|min:0.01',
            'start_date' => 'required|date',
            'end_date' => 'nullable|date|after_or_equal:start_date',
        ]);

        try {
            $this->hrFinance->createDeduction(Employee::findOrFail($data['employee_id']), $data);
        } catch (InvalidArgumentException $e) {
            return back()->withInput()->withErrors(['monthly_amount' => $e->getMessage()]);
        }

        return redirect()->route('hr.deductions')
            ->with('success', 'تم تسجيل الخصم — سيُخصم تلقائياً في مسيرات الرواتب التالية.');
    }

    public function cancelDeduction(Deduction $deduction): RedirectResponse
    {
        try {
            $this->hrFinance->cancelDeduction($deduction);
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['deduction' => $e->getMessage()]);
        }

        return redirect()->route('hr.deductions')->with('success', 'تم إلغاء الخصم.');
    }

    // ---------- نهاية الخدمة ----------

    public function eosbShow(Employee $employee): View
    {
        $settlement = $employee->eosbSettlement()->with('payroll')->first();

        if ($settlement) {
            $preview = [
                'service_days' => $settlement->service_days,
                'service_years' => (float) $settlement->service_years,
                'last_wage' => (float) $settlement->last_wage,
                'amount' => (float) $settlement->amount,
                'first_five_amount' => round((float) $settlement->last_wage * 0.5 * min((float) $settlement->service_years, 5.0), 2),
                'after_five_amount' => round((float) $settlement->last_wage * max((float) $settlement->service_years - 5.0, 0.0), 2),
            ];
            $asOf = $settlement->settlement_date->format('Y-m-d');
        } else {
            try {
                $preview = $this->hrFinance->calculateEosb($employee, Carbon::today());
            } catch (InvalidArgumentException) {
                $preview = null;
            }
            $asOf = now()->format('Y-m-d');
        }

        return view('hr.eosb_show', compact('employee', 'settlement', 'preview', 'asOf'));
    }

    public function settleEosb(Request $request, Employee $employee): RedirectResponse
    {
        $data = $request->validate([
            'settlement_date' => 'required|date',
            'notes' => 'nullable|string|max:500',
        ]);

        try {
            $settlement = $this->hrFinance->settle($employee, $data['settlement_date'], $data['notes'] ?? null);
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['settlement' => $e->getMessage()]);
        }

        $message = 'تمت تسوية نهاية خدمة ' . $employee->name . ' بمبلغ ' . number_format($settlement->amount, 2) . ' ر.س وتسجيل قيد الاستحقاق (مدين 5060 / دائن 2040).';
        if ($settlement->payroll_id) {
            $message .= ' وضُمّت المكافأة لمسيرة شهر ' . $settlement->payroll->month . '.';
        } else {
            $message .= ' مسيرة شهر التسوية مدفوعة أصلاً، فتبقى المكافأة مستحقة في حساب 2040.';
        }

        return redirect()->route('hr.eosb.show', $employee)->with('success', $message);
    }
}
