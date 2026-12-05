<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\JournalEntry;
use App\Services\JournalService;
use App\Services\ReportService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Response;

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

    /** تصدير ميزان المراجعة CSV (UTF-8 BOM ليعمل مع Excel بالعربية). */
    public function trialBalanceCsv(): Response
    {
        $trial = $this->journals->trialBalance();

        $rows = [];
        foreach ($trial['rows'] as $row) {
            $rows[] = [
                $row['code'],
                $row['name'],
                Account::TYPES[$row['type']] ?? $row['type'],
                number_format($row['debit'], 2, '.', ''),
                number_format($row['credit'], 2, '.', ''),
            ];
        }
        $rows[] = ['', '', 'الإجمالي', number_format($trial['total_debit'], 2, '.', ''), number_format($trial['total_credit'], 2, '.', '')];

        return response(
            ReportService::toCsv(['الكود', 'اسم الحساب', 'النوع', 'مدين (ر.س)', 'دائن (ر.س)'], $rows),
            200,
            ['Content-Type' => 'text/csv; charset=UTF-8', 'Content-Disposition' => 'attachment; filename="trial-balance.csv"']
        );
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

    /** تصدير قائمة الدخل CSV (سنة حالية). */
    public function profitLossCsv(): Response
    {
        $year = now()->year;
        $revenue = $this->sumByType('revenue', $year);
        $expenses = $this->sumByType('expense', $year);
        $netIncome = round($revenue['total'] - $expenses['total'], 2);

        $rows = [];
        foreach ($revenue['rows'] as $row) {
            $rows[] = ['إيرادات', $row['code'], $row['name'], number_format($row['balance'], 2, '.', '')];
        }
        $rows[] = ['إيرادات', '', 'إجمالي الإيرادات', number_format($revenue['total'], 2, '.', '')];
        foreach ($expenses['rows'] as $row) {
            $rows[] = ['مصروفات', $row['code'], $row['name'], number_format($row['balance'], 2, '.', '')];
        }
        $rows[] = ['مصروفات', '', 'إجمالي المصروفات', number_format($expenses['total'], 2, '.', '')];
        $rows[] = ['', '', 'صافي الدخل', number_format($netIncome, 2, '.', '')];

        return response(
            ReportService::toCsv(['البند', 'الكود', 'الحساب', "المبلغ (ر.س) — سنة {$year}"], $rows),
            200,
            ['Content-Type' => 'text/csv; charset=UTF-8', 'Content-Disposition' => "attachment; filename=\"profit-loss-{$year}.csv\""]
        );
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

        // صافي الأصول الثابتة = أرصدة حسابات 105x (التكلفة) + مجمع الإهلاك 1059 (رصيد دائن).
        $netFixedAssets = round(
            Account::where('code', 'like', '105%')->get()->sum(fn (Account $a) => $a->balance()),
            2
        );

        return view('accounting.balance_sheet', [
            'assets' => $assets['rows'],
            'totalAssets' => $totalAssets,
            'netFixedAssets' => $netFixedAssets,
            'liabilities' => $liabilities['rows'],
            'totalLiabilities' => $liabilities['total'],
            'equity' => $equity['rows'],
            'totalEquity' => $equity['total'],
            'netIncome' => $netIncome,
            'totalLiabilitiesEquity' => $totalLiabilitiesEquity,
            'balanced' => $totalAssets === $totalLiabilitiesEquity,
        ]);
    }

    /** تصدير الميزانية العمومية CSV. */
    public function balanceSheetCsv(): Response
    {
        $assets = $this->sumByType('asset');
        $liabilities = $this->sumByType('liability');
        $equity = $this->sumByType('equity');
        $year = now()->year;
        $netIncome = round(
            $this->sumByType('revenue', $year)['total'] - $this->sumByType('expense', $year)['total'],
            2
        );
        $totalLiabilitiesEquity = round($liabilities['total'] + $equity['total'] + $netIncome, 2);

        $rows = [];
        foreach ($assets['rows'] as $row) {
            $rows[] = ['أصول', $row['code'], $row['name'], number_format($row['balance'], 2, '.', '')];
        }
        $netFixedAssets = round(
            Account::where('code', 'like', '105%')->get()->sum(fn (Account $a) => $a->balance()),
            2
        );
        $rows[] = ['أصول', '', 'صافي الأصول الثابتة (التكلفة − مجمع الإهلاك)', number_format($netFixedAssets, 2, '.', '')];
        $rows[] = ['أصول', '', 'إجمالي الأصول', number_format($assets['total'], 2, '.', '')];
        foreach ($liabilities['rows'] as $row) {
            $rows[] = ['التزامات', $row['code'], $row['name'], number_format($row['balance'], 2, '.', '')];
        }
        $rows[] = ['التزامات', '', 'إجمالي الالتزامات', number_format($liabilities['total'], 2, '.', '')];
        foreach ($equity['rows'] as $row) {
            $rows[] = ['حقوق ملكية', $row['code'], $row['name'], number_format($row['balance'], 2, '.', '')];
        }
        $rows[] = ['حقوق ملكية', '', 'صافي دخل السنة الحالية', number_format($netIncome, 2, '.', '')];
        $rows[] = ['', '', 'إجمالي الالتزامات وحقوق الملكية', number_format($totalLiabilitiesEquity, 2, '.', '')];

        return response(
            ReportService::toCsv(['البند', 'الكود', 'الحساب', 'المبلغ (ر.س)'], $rows),
            200,
            ['Content-Type' => 'text/csv; charset=UTF-8', 'Content-Disposition' => 'attachment; filename="balance-sheet.csv"']
        );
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
