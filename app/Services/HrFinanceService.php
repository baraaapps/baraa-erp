<?php

namespace App\Services;

use App\Models\Deduction;
use App\Models\Employee;
use App\Models\EndOfServiceSettlement;
use App\Models\Payroll;
use App\Models\PayrollAdvanceRepayment;
use App\Models\PayrollDeductionItem;
use App\Models\SalaryAdvance;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * HR finance service (v1.8): salary advances, payroll deductions and
 * end-of-service benefit (EOSB) per Saudi labor law.
 *
 * --- EOSB formula (Saudi Labor Law, Article 84) ---
 * wage  = the employee's LAST monthly wage = basic_salary + allowances
 *         (the fixed monthly wage as stored on the employee record).
 * years = calendar days of service (hire_date .. settlement_date) / 365,
 *         rounded to 4 decimals; fractional years are prorated.
 * amount = wage x (0.5 x min(years, 5) + 1.0 x max(years - 5, 0))
 *   i.e. half a month's wage per year for the first 5 years, then one
 *   month's wage per year after that.
 *
 * Assumptions (documented): the full Article 84 award is paid. The
 * resignation reductions of Article 85 (1/3 after 2–5 years, 2/3 after
 * 5–10 years for an employee who resigns) are NOT applied in v1.8 —
 * the settlement assumes termination / end of contract / employer-
 * initiated separation. Unpaid leave does not reduce the service
 * period in v1.8. The wage excludes variable commissions/overtime
 * (none are stored in this ERP).
 *
 * --- Accounting ---
 * Advance:  Dr 1070 (سلف الموظفين) / Cr 1010 cash or 1020 bank.
 *           Repayment happens inside payroll: pay() credits 1070.
 * Deduction: nothing is posted when the deduction is created. When it
 *           is withheld in a payroll, pay() credits 4020 (إيرادات أخرى
 *           — استرداد خصم) for the withheld amount, so the salary
 *           expense is not overstated by money the company keeps.
 * EOSB:     settlement posts Dr 5060 (مصروف مكافأة نهاية الخدمة)
 *           / Cr 2040 (مستحقات نهاية الخدمة). The amount is then
 *           claimed into the settlement month's payroll; pay() clears
 *           the payable with Dr 2040 / Cr 1010 (cash) as part of the
 *           payroll journal. If that month's payroll is already paid
 *           before settlement, the amount stays payable in 2040.
 */
class HrFinanceService
{
    public const ADVANCE_ACCOUNT = '1070';
    public const EOSB_PAYABLE_ACCOUNT = '2040';
    public const EOSB_EXPENSE_ACCOUNT = '5060';
    public const DEDUCTION_RECOVERY_ACCOUNT = '4020';

    // ---------- Salary advances ----------

    public function createAdvance(Employee $employee, array $data): SalaryAdvance
    {
        $amount = round((float) ($data['amount'] ?? 0), 2);
        $monthly = round((float) ($data['monthly_repayment'] ?? 0), 2);
        $method = $data['payment_method'] ?? 'cash';
        $date = $data['date'] ?? now()->format('Y-m-d');

        if (! $employee->is_active) {
            throw new InvalidArgumentException('لا يمكن منح سلفة لموظف غير نشط (منتهية خدمته).');
        }
        if ($amount <= 0) {
            throw new InvalidArgumentException('مبلغ السلفة يجب أن يكون أكبر من صفر.');
        }
        if ($monthly <= 0) {
            throw new InvalidArgumentException('القسط الشهري للسلفة يجب أن يكون أكبر من صفر.');
        }
        if ($monthly > $amount) {
            throw new InvalidArgumentException('القسط الشهري لا يمكن أن يتجاوز مبلغ السلفة.');
        }
        if (! in_array($method, ['cash', 'bank'], true)) {
            throw new InvalidArgumentException('طريقة الصرف غير صحيحة.');
        }

        return DB::transaction(function () use ($employee, $data, $amount, $monthly, $method, $date) {
            $entry = app(JournalService::class)->post(
                $date,
                'سلفة راتب — ' . $employee->name,
                [
                    ['account_code' => self::ADVANCE_ACCOUNT, 'debit' => $amount, 'credit' => 0, 'description' => 'سلفة للموظف ' . $employee->name],
                    ['account_code' => $method === 'bank' ? '1020' : '1010', 'debit' => 0, 'credit' => $amount, 'description' => 'صرف سلفة للموظف ' . $employee->name],
                ],
                'salary_advance',
                0
            );

            $advance = SalaryAdvance::create([
                'employee_id' => $employee->id,
                'date' => $date,
                'amount' => $amount,
                'monthly_repayment' => $monthly,
                'reason' => $data['reason'] ?? null,
                'payment_method' => $method,
                'status' => 'active',
                'journal_entry_id' => $entry->id,
            ]);

            // ربط القيد بالسلفة بعد إنشائها (المرجع يحتاج المعرّف).
            $entry->update(['reference_id' => $advance->id]);

            return $advance;
        });
    }

    public function cancelAdvance(SalaryAdvance $advance): void
    {
        if ($advance->status !== 'active') {
            throw new InvalidArgumentException('السلفة ليست نشطة.');
        }
        if ($advance->repaidAmount() > 0) {
            throw new InvalidArgumentException('لا يمكن إلغاء سلفة سُدد منها جزء عبر الرواتب.');
        }

        DB::transaction(function () use ($advance) {
            // إزالة الأقساط المحجوزة في مسيرات مسودة حتى لا تُخصم لاحقاً.
            PayrollAdvanceRepayment::where('salary_advance_id', $advance->id)
                ->whereHas('payroll', fn ($q) => $q->where('status', 'draft'))
                ->delete();

            $advance->status = 'cancelled';
            $advance->save();
        });
    }

    /**
     * أقساط السلفة المستحقة في مسيرة شهر معيّن، بحدّ أقصى $available حتى
     * لا يصبح الصافي سالباً. ينشئ صفوف PayrollAdvanceRepayment للمسيرة.
     * المتبقي يُحسب بعد خصم كل الأقساط المحجوزة في مسيرات أخرى (مسودة أو
     * مدفوعة) — فالقسط الشهري لا يُحجز مرتين للشهر نفسه.
     */
    public function advanceRepaymentsFor(Employee $employee, Payroll $payroll, float $available): array
    {
        $rows = [];

        $advances = SalaryAdvance::where('employee_id', $employee->id)
            ->where('status', 'active')
            ->orderBy('date')
            ->orderBy('id')
            ->get();

        foreach ($advances as $advance) {
            if ($available <= 0) {
                break;
            }

            $alreadyScheduled = (float) PayrollAdvanceRepayment::where('salary_advance_id', $advance->id)
                ->where('payroll_id', '!=', $payroll->id)
                ->sum('amount');
            $remaining = round((float) $advance->amount - $alreadyScheduled, 2);
            if ($remaining <= 0) {
                continue;
            }

            $repay = round(min((float) $advance->monthly_repayment, $remaining, $available), 2);
            if ($repay <= 0) {
                continue;
            }

            $rows[] = PayrollAdvanceRepayment::create([
                'payroll_id' => $payroll->id,
                'salary_advance_id' => $advance->id,
                'amount' => $repay,
            ]);
            $available = round($available - $repay, 2);
        }

        return $rows;
    }

    // ---------- Deductions ----------

    public function createDeduction(Employee $employee, array $data): Deduction
    {
        $type = $data['type'] ?? 'one_off';
        $monthly = round((float) ($data['monthly_amount'] ?? 0), 2);
        $total = isset($data['total_amount']) && $data['total_amount'] !== '' && $data['total_amount'] !== null
            ? round((float) $data['total_amount'], 2)
            : null;

        if (! $employee->is_active) {
            throw new InvalidArgumentException('لا يمكن إضافة خصم لموظف غير نشط (منتهية خدمته).');
        }
        if (! in_array($type, ['one_off', 'recurring'], true)) {
            throw new InvalidArgumentException('نوع الخصم غير صحيح.');
        }
        if ($monthly <= 0) {
            throw new InvalidArgumentException('مبلغ الخصم الشهري يجب أن يكون أكبر من صفر.');
        }
        if ($type === 'one_off') {
            // الخصم لمرة واحدة يُسترد كاملاً: المبلغ الشهري = الإجمالي.
            $total = $monthly;
        } elseif ($total !== null && $total < $monthly) {
            throw new InvalidArgumentException('إجمالي الخصم المتكرر لا يمكن أن يكون أقل من مبلغه الشهري.');
        }
        if (empty($data['reason'])) {
            throw new InvalidArgumentException('سبب الخصم مطلوب.');
        }

        return Deduction::create([
            'employee_id' => $employee->id,
            'type' => $type,
            'reason' => $data['reason'],
            'monthly_amount' => $monthly,
            'total_amount' => $total,
            'start_date' => $data['start_date'] ?? now()->format('Y-m-d'),
            'end_date' => $data['end_date'] ?? null,
            'status' => 'active',
        ]);
    }

    public function cancelDeduction(Deduction $deduction): void
    {
        if ($deduction->status !== 'active') {
            throw new InvalidArgumentException('الخصم ليس نشطاً.');
        }

        DB::transaction(function () use ($deduction) {
            PayrollDeductionItem::where('deduction_id', $deduction->id)
                ->whereHas('payroll', fn ($q) => $q->where('status', 'draft'))
                ->delete();

            $deduction->status = 'cancelled';
            $deduction->save();
        });
    }

    /**
     * الخصومات المستحقة في مسيرة شهر معيّن، بحدّ أقصى $available.
     * الخصم لمرة واحدة يُخصم كاملاً في أول مسيرة تالية (أو ما أمكن منها
     * إن ضاق الصافي، ويُستكمل في الشهر التالي). المتكرر يُخصم شهرياً
     * حتى بلوغ إجماليه (إن حُدد) أو تاريخ نهايته أو إلغائه.
     */
    public function deductionItemsFor(Employee $employee, Payroll $payroll, float $available): array
    {
        $rows = [];
        $monthStart = Carbon::parse($payroll->month . '-01');
        $monthEnd = $monthStart->copy()->endOfMonth();

        $deductions = Deduction::where('employee_id', $employee->id)
            ->where('status', 'active')
            ->where('start_date', '<=', $monthEnd->format('Y-m-d'))
            ->where(function ($q) use ($monthStart) {
                $q->whereNull('end_date')->orWhere('end_date', '>=', $monthStart->format('Y-m-d'));
            })
            ->orderBy('start_date')
            ->orderBy('id')
            ->get();

        foreach ($deductions as $deduction) {
            if ($available <= 0) {
                break;
            }

            $remaining = $deduction->remainingToRecover();
            $amount = round(min((float) $deduction->monthly_amount, $remaining ?? (float) $deduction->monthly_amount, $available), 2);
            if ($amount <= 0) {
                continue;
            }

            $rows[] = PayrollDeductionItem::create([
                'payroll_id' => $payroll->id,
                'deduction_id' => $deduction->id,
                'amount' => $amount,
            ]);
            $available = round($available - $amount, 2);
        }

        return $rows;
    }

    // ---------- End of service (EOSB) ----------

    /** المعادلة الخالصة: نصف شهر عن كل سنة من أول 5 سنوات + شهر كامل عن كل سنة بعدها. */
    public static function calculateFromYears(float $years, float $wage): float
    {
        $firstFive = min($years, 5.0);
        $afterFive = max($years - 5.0, 0.0);

        return round($wage * (0.5 * $firstFive + $afterFive), 2);
    }

    /**
     * @return array{service_days:int, service_years:float, last_wage:float, amount:float, first_five_amount:float, after_five_amount:float}
     */
    public function calculateEosb(Employee $employee, Carbon $endDate): array
    {
        if (! $employee->hire_date) {
            throw new InvalidArgumentException('لا يمكن حساب مكافأة نهاية الخدمة: تاريخ تعيين الموظف غير مسجل.');
        }

        $hire = Carbon::parse($employee->hire_date->format('Y-m-d'));
        $end = $endDate->copy()->startOfDay();
        if ($end->lt($hire)) {
            throw new InvalidArgumentException('تاريخ التسوية لا يمكن أن يسبق تاريخ التعيين.');
        }

        $days = (int) $hire->diffInDays($end);
        $years = round($days / 365, 4);
        $wage = round($employee->grossSalary(), 2);
        $firstFive = min($years, 5.0);
        $afterFive = max($years - 5.0, 0.0);

        return [
            'service_days' => $days,
            'service_years' => $years,
            'last_wage' => $wage,
            'amount' => self::calculateFromYears($years, $wage),
            'first_five_amount' => round($wage * 0.5 * $firstFive, 2),
            'after_five_amount' => round($wage * $afterFive, 2),
        ];
    }

    /**
     * تسوية نهاية الخدمة: تحسب المكافأة، ترحّل قيد الاستحقاق
     * (مدين 5060 / دائن 2040)، تُضمّن المكافأة في مسيرة شهر التسوية
     * (تُنشأ إن لم توجد، ما لم تكن مدفوعة أصلاً)، وتُنهي خدمة الموظف.
     * تسوية ثانية للموظف نفسه مرفوضة (قيد unique على employee_id أيضاً).
     */
    public function settle(Employee $employee, string $settlementDate, ?string $notes = null): EndOfServiceSettlement
    {
        if ($employee->eosbSettlement()->exists()) {
            throw new InvalidArgumentException('تمت تسوية نهاية خدمة هذا الموظف من قبل — لا يمكن التسوية مرتين.');
        }

        $calc = $this->calculateEosb($employee, Carbon::parse($settlementDate));
        $month = Carbon::parse($settlementDate)->format('Y-m');

        return DB::transaction(function () use ($employee, $settlementDate, $notes, $calc, $month) {
            $entry = app(JournalService::class)->post(
                $settlementDate,
                'مكافأة نهاية خدمة — ' . $employee->name,
                [
                    ['account_code' => self::EOSB_EXPENSE_ACCOUNT, 'debit' => $calc['amount'], 'credit' => 0, 'description' => 'مكافأة نهاية خدمة ' . $employee->name],
                    ['account_code' => self::EOSB_PAYABLE_ACCOUNT, 'debit' => 0, 'credit' => $calc['amount'], 'description' => 'مستحق نهاية خدمة ' . $employee->name],
                ],
                'eosb_settlement',
                0
            );

            $settlement = EndOfServiceSettlement::create([
                'employee_id' => $employee->id,
                'settlement_date' => $settlementDate,
                'service_days' => $calc['service_days'],
                'service_years' => $calc['service_years'],
                'last_wage' => $calc['last_wage'],
                'amount' => $calc['amount'],
                'journal_entry_id' => $entry->id,
                'notes' => $notes,
            ]);

            $entry->update(['reference_id' => $settlement->id]);

            $employee->is_active = false;
            $employee->save();

            // ضمّ المكافأة لمسيرة شهر التسوية (تُنشأ إن لم توجد). إن كانت
            // مسيرة الشهر مدفوعة أصلاً، تبقى المكافأة مستحقة في 2040.
            $existing = Payroll::where('employee_id', $employee->id)->where('month', $month)->first();
            if (! $existing || $existing->status !== 'paid') {
                app(PayrollService::class)->compute($employee->fresh(), $month);
            }

            return $settlement->fresh();
        });
    }

    /** بعد صرف مسيرة: أغلق السلف والخصومات التي اكتمل استردادها. */
    public function finalizePayroll(Payroll $payroll): void
    {
        foreach ($payroll->advanceRepayments as $row) {
            $advance = $row->advance;
            if ($advance && $advance->status === 'active' && $advance->outstandingBalance() <= 0) {
                $advance->status = 'repaid';
                $advance->save();
            }
        }

        foreach ($payroll->deductionItems as $row) {
            $deduction = $row->deduction;
            if (! $deduction || $deduction->status !== 'active') {
                continue;
            }
            $remaining = $deduction->remainingToRecover();
            if ($remaining !== null && $remaining <= 0) {
                $deduction->status = 'completed';
                $deduction->save();
            }
        }
    }
}
