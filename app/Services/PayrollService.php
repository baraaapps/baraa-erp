<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\EndOfServiceSettlement;
use App\Models\Payroll;
use App\Models\PayrollAdvanceRepayment;
use App\Models\PayrollDeductionItem;
use Carbon\Carbon;

/**
 * HR payroll service — GOSI rules per baraa-erp spec (section E).
 *
 * Saudi:   gosi_employee = round(gross * 10%, 2)  (9% pension + 1% SANED)
 *          gosi_employer = round(gross * 12%, 2)
 * Non-Saudi: gosi_employee = 0
 *          gosi_employer = round(gross * 2%, 2)   (occupational hazards only)
 * net = gross - gosi_employee.
 *
 * v1.8: compute() also pulls in salary-advance repayments, active
 * deductions and (where applicable) the EOSB settlement of the month:
 * net = gross − gosi_employee − advance_repayment − deductions_total
 *       + eosb_amount. Repayments/deductions are capped so the net
 * never goes below zero. pay() extends the journal with the matching
 * lines (Cr 1070 advance recovery, Cr 4020 deductions, Dr 2040 EOSB).
 * compute() only creates/updates a DRAFT payroll — it never posts journals.
 * pay() posts the journal via JournalService (Accounting module) and marks
 * the payroll 'paid'.
 *
 * NOTE (integration assumption): JournalService is built in parallel by the
 * Accounting worker and may not exist yet. pay() resolves it through the
 * container exactly per the spec interface:
 *   post(string $date, string $description, array $lines,
 *        ?string $referenceType, ?int $referenceId): JournalEntry
 * If the class is not yet present, pay() fails with a container resolution
 * error — the coordinator re-runs the HR pay tests once Accounting lands.
 */
class PayrollService
{
    public function compute(Employee $employee, string $month): Payroll
    {
        $basic = round((float) $employee->basic_salary, 2);
        $allowances = round((float) $employee->allowances, 2);
        $gross = round($basic + $allowances, 2);

        if ($employee->nationality === 'saudi') {
            $gosiEmployee = round($gross * 0.10, 2);
            $gosiEmployer = round($gross * 0.12, 2);
        } else {
            $gosiEmployee = 0.00;
            $gosiEmployer = round($gross * 0.02, 2);
        }

        $existing = Payroll::where('employee_id', $employee->id)
            ->where('month', $month)
            ->first();

        // A paid payroll is final — never recompute it.
        if ($existing && $existing->status === 'paid') {
            return $existing;
        }

        // إعادة حساب مسودة: احذف تفصيلات السلف/الخصومات القديمة أولاً ثم
        // أعد اشتقاقها (حتى لا تتضاعف عند توليد الشهر مرتين).
        if ($existing) {
            $existing->advanceRepayments()->delete();
            $existing->deductionItems()->delete();
        }

        $payroll = Payroll::updateOrCreate(
            ['employee_id' => $employee->id, 'month' => $month],
            [
                'basic_salary' => $basic,
                'allowances' => $allowances,
                'gross' => $gross,
                'gosi_employee' => $gosiEmployee,
                'gosi_employer' => $gosiEmployer,
                'advance_repayment' => 0,
                'deductions_total' => 0,
                'eosb_amount' => 0,
                'net' => round($gross - $gosiEmployee, 2),
                'status' => 'draft',
            ]
        );

        // --- v1.8: السلف والخصومات ونهاية الخدمة تدخل المسيرة تلقائياً ---
        // السقف: الصافي قبل الخصومات (الإجمالي − حصة الموظف) حتى لا يصبح
        // الصافي سالباً؛ السلف أولاً ثم الخصومات.
        /** @var HrFinanceService $hrFinance */
        $hrFinance = app(HrFinanceService::class);
        $available = round($gross - $gosiEmployee, 2);

        $advanceRows = $hrFinance->advanceRepaymentsFor($employee, $payroll, $available);
        $advanceTotal = round(collect($advanceRows)->sum('amount'), 2);
        $available = round($available - $advanceTotal, 2);

        $deductionRows = $hrFinance->deductionItemsFor($employee, $payroll, $available);
        $deductionTotal = round(collect($deductionRows)->sum('amount'), 2);

        // مكافأة نهاية الخدمة: تسوية بتاريخ في هذا الشهر ولم تُضمّ لمسيرة
        // أخرى بعد (أو مضمومة لهذه المسيرة أصلاً).
        $eosbAmount = 0.0;
        $monthStart = Carbon::parse($month . '-01');
        $monthEnd = $monthStart->copy()->endOfMonth();
        $settlement = EndOfServiceSettlement::where('employee_id', $employee->id)
            ->whereBetween('settlement_date', [$monthStart->format('Y-m-d'), $monthEnd->format('Y-m-d')])
            ->where(function ($q) use ($payroll) {
                $q->whereNull('payroll_id')->orWhere('payroll_id', $payroll->id);
            })
            ->first();
        if ($settlement) {
            $eosbAmount = round((float) $settlement->amount, 2);
            if ($settlement->payroll_id !== $payroll->id) {
                $settlement->payroll_id = $payroll->id;
                $settlement->save();
            }
        }

        $net = round($gross - $gosiEmployee - $advanceTotal - $deductionTotal + $eosbAmount, 2);

        $payroll->update([
            'advance_repayment' => $advanceTotal,
            'deductions_total' => $deductionTotal,
            'eosb_amount' => $eosbAmount,
            'net' => $net,
        ]);

        return $payroll->fresh();
    }

    public function pay(Payroll $payroll): void
    {
        if ($payroll->status === 'paid') {
            return;
        }

        /** @var JournalService $journal */
        $journal = app(JournalService::class);

        $gosiTotal = round((float) $payroll->gosi_employee + (float) $payroll->gosi_employer, 2);
        $advanceRepayment = round((float) $payroll->advance_repayment, 2);
        $deductionsTotal = round((float) $payroll->deductions_total, 2);
        $eosbAmount = round((float) $payroll->eosb_amount, 2);

        // NOTE (spec correction): the spec's three lines — Dr 5020 gross /
        // Cr 1010 net / Cr 2030 (gosi_employee + gosi_employer) — do NOT
        // balance: gross (10500) != net (9450) + total GOSI (2310). The
        // employer's GOSI share is an additional expense, so a second
        // Dr 5020 line for gosi_employer is required for the entry to
        // balance (JournalService rejects unbalanced entries).
        // Total Dr = gross + gosi_employer = net + gosi_employee + gosi_employer = Total Cr.
        //
        // v1.8: the same identity holds with advances / deductions / EOSB,
        // because net = gross − gosi_employee − advance − deductions + eosb:
        //   Dr 5020 gross + Dr 5020 gosi_employer (+ Dr 2040 eosb, clearing
        //   the payable created at settlement)
        // = Cr 1010 net + Cr 2030 GOSI total + Cr 1070 advance repayment
        //   (reduces the advance receivable) + Cr 4020 deductions
        //   (recovery of withheld amounts).
        $lines = [
            ['account_code' => '5020', 'debit' => (float) $payroll->gross, 'credit' => 0, 'description' => 'الراتب الإجمالي'],
            ['account_code' => '5020', 'debit' => (float) $payroll->gosi_employer, 'credit' => 0, 'description' => 'حصة صاحب العمل من التأمينات الاجتماعية'],
            ['account_code' => '1010', 'debit' => 0, 'credit' => (float) $payroll->net, 'description' => 'صافي الراتب المستحق'],
            ['account_code' => '2030', 'debit' => 0, 'credit' => $gosiTotal, 'description' => 'التأمينات الاجتماعية (موظف + صاحب عمل)'],
        ];
        if ($eosbAmount > 0) {
            array_splice($lines, 2, 0, [[
                'account_code' => '2040', 'debit' => $eosbAmount, 'credit' => 0,
                'description' => 'صرف مكافأة نهاية الخدمة (تسوية المستحق)',
            ]]);
        }
        if ($advanceRepayment > 0) {
            $lines[] = [
                'account_code' => '1070', 'debit' => 0, 'credit' => $advanceRepayment,
                'description' => 'استرداد سلفة من راتب ' . $payroll->month,
            ];
        }
        if ($deductionsTotal > 0) {
            $lines[] = [
                'account_code' => '4020', 'debit' => 0, 'credit' => $deductionsTotal,
                'description' => 'خصومات مستردة من راتب ' . $payroll->month,
            ];
        }

        $journal->post(
            now()->format('Y-m-d'),
            'راتب ' . $payroll->employee->name . ' — ' . $payroll->month,
            $lines,
            'payroll',
            $payroll->id
        );

        $payroll->status = 'paid';
        $payroll->save();

        // v1.8: أغلق السلف والخصومات التي اكتمل استردادها بهذا الصرف.
        app(HrFinanceService::class)->finalizePayroll($payroll->fresh());
    }
}
