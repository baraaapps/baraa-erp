<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\Payroll;

/**
 * HR payroll service — GOSI rules per baraa-erp spec (section E).
 *
 * Saudi:   gosi_employee = round(gross * 10%, 2)  (9% pension + 1% SANED)
 *          gosi_employer = round(gross * 12%, 2)
 * Non-Saudi: gosi_employee = 0
 *          gosi_employer = round(gross * 2%, 2)   (occupational hazards only)
 * net = gross - gosi_employee.
 *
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

        $net = round($gross - $gosiEmployee, 2);

        $existing = Payroll::where('employee_id', $employee->id)
            ->where('month', $month)
            ->first();

        // A paid payroll is final — never recompute it.
        if ($existing && $existing->status === 'paid') {
            return $existing;
        }

        return Payroll::updateOrCreate(
            ['employee_id' => $employee->id, 'month' => $month],
            [
                'basic_salary' => $basic,
                'allowances' => $allowances,
                'gross' => $gross,
                'gosi_employee' => $gosiEmployee,
                'gosi_employer' => $gosiEmployer,
                'net' => $net,
                'status' => 'draft',
            ]
        );
    }

    public function pay(Payroll $payroll): void
    {
        if ($payroll->status === 'paid') {
            return;
        }

        /** @var JournalService $journal */
        $journal = app(JournalService::class);

        $gosiTotal = round((float) $payroll->gosi_employee + (float) $payroll->gosi_employer, 2);

        // NOTE (spec correction): the spec's three lines — Dr 5020 gross /
        // Cr 1010 net / Cr 2030 (gosi_employee + gosi_employer) — do NOT
        // balance: gross (10500) != net (9450) + total GOSI (2310). The
        // employer's GOSI share is an additional expense, so a second
        // Dr 5020 line for gosi_employer is required for the entry to
        // balance (JournalService rejects unbalanced entries).
        // Total Dr = gross + gosi_employer = net + gosi_employee + gosi_employer = Total Cr.
        $journal->post(
            now()->format('Y-m-d'),
            'راتب ' . $payroll->employee->name . ' — ' . $payroll->month,
            [
                ['account_code' => '5020', 'debit' => (float) $payroll->gross, 'credit' => 0, 'description' => 'الراتب الإجمالي'],
                ['account_code' => '5020', 'debit' => (float) $payroll->gosi_employer, 'credit' => 0, 'description' => 'حصة صاحب العمل من التأمينات الاجتماعية'],
                ['account_code' => '1010', 'debit' => 0, 'credit' => (float) $payroll->net, 'description' => 'صافي الراتب المستحق'],
                ['account_code' => '2030', 'debit' => 0, 'credit' => $gosiTotal, 'description' => 'التأمينات الاجتماعية (موظف + صاحب عمل)'],
            ],
            'payroll',
            $payroll->id
        );

        $payroll->status = 'paid';
        $payroll->save();
    }
}
