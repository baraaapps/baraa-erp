<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\JournalEntry;
use App\Services\JournalService;
use Illuminate\Contracts\View\View;

class AccountingController extends Controller
{
    public function __construct(protected JournalService $journals)
    {
    }

    public function index(): View
    {
        $accounts = Account::with('lines')->orderBy('code')->get();

        $totals = [];
        foreach (Account::TYPES as $type => $label) {
            $totals[$type] = round($accounts->where('type', $type)->sum(fn (Account $a) => $a->balance()), 2);
        }

        return view('accounting.index', compact('accounts', 'totals'));
    }

    public function journals(): View
    {
        $entries = JournalEntry::with('lines.account')
            ->orderByDesc('date')
            ->orderByDesc('id')
            ->paginate(20);

        return view('accounting.journals', compact('entries'));
    }

    public function showJournal(JournalEntry $entry): View
    {
        $entry->load('lines.account');

        return view('accounting.journal_show', compact('entry'));
    }

    public function trialBalance(): View
    {
        $trial = $this->journals->trialBalance();

        return view('accounting.trial_balance', [
            'rows' => $trial['rows'],
            'totalDebit' => $trial['total_debit'],
            'totalCredit' => $trial['total_credit'],
        ]);
    }

    public function profitLoss(): View
    {
        $year = now()->year;

        $revenue = $this->sumByType('revenue', $year);
        $expenses = $this->sumByType('expense', $year);

        return view('accounting.profit_loss', [
            'year' => $year,
            'revenue' => $revenue['rows'],
            'totalRevenue' => $revenue['total'],
            'expenses' => $expenses['rows'],
            'totalExpenses' => $expenses['total'],
            'netIncome' => round($revenue['total'] - $expenses['total'], 2),
        ]);
    }

    public function balanceSheet(): View
    {
        $assets = $this->sumByType('asset');
        $liabilities = $this->sumByType('liability');
        $equity = $this->sumByType('equity');

        // Current-year profit is not yet in an equity account, so it is
        // shown separately to keep the sheet balanced.
        $year = now()->year;
        $netIncome = round(
            $this->sumByType('revenue', $year)['total'] - $this->sumByType('expense', $year)['total'],
            2
        );

        $totalAssets = $assets['total'];
        $totalLiabilitiesEquity = round($liabilities['total'] + $equity['total'] + $netIncome, 2);

        return view('accounting.balance_sheet', [
            'assets' => $assets['rows'],
            'totalAssets' => $totalAssets,
            'liabilities' => $liabilities['rows'],
            'totalLiabilities' => $liabilities['total'],
            'equity' => $equity['rows'],
            'totalEquity' => $equity['total'],
            'netIncome' => $netIncome,
            'totalLiabilitiesEquity' => $totalLiabilitiesEquity,
            'balanced' => $totalAssets === $totalLiabilitiesEquity,
        ]);
    }

    /**
     * Per-account normal balances for one type, optionally restricted to a year.
     *
     * @return array{rows: array<int, array{code: string, name: string, balance: float}>, total: float}
     */
    protected function sumByType(string $type, ?int $year = null): array
    {
        $rows = [];
        $total = 0.0;

        foreach (Account::byType($type)->orderBy('code')->get() as $account) {
            $query = $account->lines()->join('journal_entries', 'journal_lines.journal_entry_id', '=', 'journal_entries.id');
            if ($year !== null) {
                $query->whereYear('journal_entries.date', $year);
            }
            $debit = round((float) $query->sum('journal_lines.debit'), 2);
            $credit = round((float) $query->sum('journal_lines.credit'), 2);

            $balance = round(in_array($type, ['asset', 'expense'], true)
                ? $debit - $credit
                : $credit - $debit, 2);

            $rows[] = ['code' => $account->code, 'name' => $account->name, 'balance' => $balance];
            $total = round($total + $balance, 2);
        }

        return ['rows' => $rows, 'total' => $total];
    }
}
