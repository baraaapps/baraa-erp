<?php

namespace App\Services;

use App\Models\Account;
use App\Models\JournalEntry;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class JournalService
{
    /**
     * Post a balanced journal entry.
     *
     * @param  array  $lines  [['account_code'=>'1010','debit'=>100.00,'credit'=>0,'description'=>'...'], ...]
     *
     * @throws InvalidArgumentException when lines are unbalanced, a line has
     *         debit AND credit, a line is zero, or an account code is unknown.
     */
    public function post(string $date, string $description, array $lines, ?string $referenceType = null, ?int $referenceId = null): JournalEntry
    {
        if (empty($lines)) {
            throw new InvalidArgumentException('القيد يجب أن يحتوي على سطر واحد على الأقل.');
        }

        $totalDebit = 0.0;
        $totalCredit = 0.0;
        $resolved = [];

        foreach ($lines as $line) {
            $code = $line['account_code'] ?? null;
            $debit = round((float) ($line['debit'] ?? 0), 2);
            $credit = round((float) ($line['credit'] ?? 0), 2);

            $account = $code !== null ? Account::where('code', $code)->first() : null;
            if (! $account) {
                throw new InvalidArgumentException("الحساب غير موجود: {$code}");
            }

            if ($debit > 0 && $credit > 0) {
                throw new InvalidArgumentException("السطر لا يمكن أن يحتوي على مدين ودائن معًا (الحساب {$code}).");
            }

            if ($debit == 0 && $credit == 0) {
                throw new InvalidArgumentException("السطر لا يمكن أن يكون صفرًا (الحساب {$code}).");
            }

            if ($debit < 0 || $credit < 0) {
                throw new InvalidArgumentException("المبالغ لا يمكن أن تكون سالبة (الحساب {$code}).");
            }

            $totalDebit = round($totalDebit + $debit, 2);
            $totalCredit = round($totalCredit + $credit, 2);

            $resolved[] = [
                'account_id' => $account->id,
                'debit' => $debit,
                'credit' => $credit,
                'description' => $line['description'] ?? null,
            ];
        }

        if ($totalDebit !== $totalCredit) {
            throw new InvalidArgumentException(
                "القيد غير متوازن: مجموع المدين {$totalDebit} لا يساوي مجموع الدائن {$totalCredit}."
            );
        }

        return DB::transaction(function () use ($date, $description, $referenceType, $referenceId, $resolved) {
            $year = substr($date, 0, 4);
            $count = JournalEntry::where('number', 'like', "JE-{$year}-%")->count() + 1;
            $number = sprintf('JE-%s-%04d', $year, $count);

            $entry = JournalEntry::create([
                'number' => $number,
                'date' => $date,
                'description' => $description,
                'reference_type' => $referenceType,
                'reference_id' => $referenceId,
            ]);

            foreach ($resolved as $line) {
                $entry->lines()->create($line);
            }

            return $entry;
        });
    }

    public function accountBalance(string $code): float
    {
        $account = Account::where('code', $code)->first();

        if (! $account) {
            throw new InvalidArgumentException("الحساب غير موجود: {$code}");
        }

        return $account->balance();
    }

    /**
     * Trial balance.
     *
     * @return array{rows: array<int, array{code: string, name: string, type: string, debit: float, credit: float}>, total_debit: float, total_credit: float}
     */
    public function trialBalance(): array
    {
        $rows = [];
        $totalDebit = 0.0;
        $totalCredit = 0.0;

        foreach (Account::orderBy('code')->get() as $account) {
            $debit = round((float) $account->lines()->sum('debit'), 2);
            $credit = round((float) $account->lines()->sum('credit'), 2);

            // Normal balance side per account type.
            if (in_array($account->type, ['asset', 'expense'], true)) {
                $net = round($debit - $credit, 2);
                $rowDebit = $net >= 0 ? $net : 0.0;
                $rowCredit = $net < 0 ? -$net : 0.0;
            } else {
                $net = round($credit - $debit, 2);
                $rowCredit = $net >= 0 ? $net : 0.0;
                $rowDebit = $net < 0 ? -$net : 0.0;
            }

            $rows[] = [
                'code' => $account->code,
                'name' => $account->name,
                'type' => $account->type,
                'debit' => $rowDebit,
                'credit' => $rowCredit,
            ];

            $totalDebit = round($totalDebit + $rowDebit, 2);
            $totalCredit = round($totalCredit + $rowCredit, 2);
        }

        return [
            'rows' => $rows,
            'total_debit' => $totalDebit,
            'total_credit' => $totalCredit,
        ];
    }
}
