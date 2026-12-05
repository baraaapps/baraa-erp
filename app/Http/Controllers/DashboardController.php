<?php

namespace App\Http\Controllers;

use App\Services\StockService;
use App\Services\NotificationService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Dashboard (module F): KPIs, recent invoices, 6-month revenue chart.
 *
 * Other modules (Accounting / Inventory / Sales / Purchases) are built in
 * parallel and may not exist yet, so every KPI query is guarded:
 * missing tables/services degrade to 0 / empty lists and the dashboard
 * still renders 200. Once the other modules land, the guards pass and
 * the KPIs fill in automatically — no change needed here.
 */
class DashboardController extends Controller
{
    public function index()
    {
        $now = Carbon::now();

        // (v1.10) فحص التنبيهات عند فتح لوحة التحكم: يولّد إشعارات
        // الأنواع الأربعة من البيانات الحقيقية (مع منع التكرار)،
        // فيرى المستخدم تنبيهاته دون انتظار أمر artisan.
        try {
            if (Schema::hasTable('notifications') && class_exists(NotificationService::class)) {
                app(NotificationService::class)->scanAll();
            }
        } catch (\Throwable) {
            // التنبيه ثانوي — لا يمنع عرض لوحة التحكم.
        }

        $monthStart = $now->copy()->startOfMonth()->format('Y-m-d');
        $monthEnd = $now->copy()->endOfMonth()->format('Y-m-d');

        $kpis = [
            'revenue' => $this->revenueThisMonth($monthStart, $monthEnd),
            'expenses' => $this->expensesThisMonth($monthStart, $monthEnd),
            'stockValue' => $this->stockValue(),
            'receivables' => $this->outstandingReceivables(),
            'payables' => $this->outstandingPayables(),
            'lowStock' => $this->lowStockCount(),
            'installments' => $this->installmentsSummary(),
        ];

        return view('dashboard.index', [
            'kpis' => $kpis,
            'recentInvoices' => $this->recentInvoices(),
            'monthlyRevenue' => $this->monthlyRevenue(),
        ]);
    }

    /** ملخص الأقساط (v1.6): متأخرة + مستحقة خلال 7 أيام؛ صفر إن لم توجد الجداول بعد. */
    protected function installmentsSummary(): array
    {
        if (! Schema::hasTable('installment_plans') || ! Schema::hasTable('installments')
            || ! class_exists(\App\Services\InstallmentService::class)) {
            return ['overdue_count' => 0, 'overdue_amount' => 0.0, 'due_soon_count' => 0, 'due_soon_amount' => 0.0];
        }

        return app(\App\Services\InstallmentService::class)->summary();
    }

    /** Revenue this month = sum of issued invoices' totals (issued / partially paid / paid). */
    protected function revenueThisMonth(string $from, string $to): float
    {
        if (! Schema::hasTable('invoices')) {
            return 0.0;
        }

        return (float) DB::table('invoices')
            ->whereIn('status', ['issued', 'partially_paid', 'paid'])
            ->whereBetween('date', [$from, $to])
            ->sum('total');
    }

    /** Expenses this month = sum of journal-line debits on expense accounts. */
    protected function expensesThisMonth(string $from, string $to): float
    {
        if (! Schema::hasTable('journal_lines') || ! Schema::hasTable('journal_entries') || ! Schema::hasTable('accounts')) {
            return 0.0;
        }

        return (float) DB::table('journal_lines')
            ->join('journal_entries', 'journal_lines.journal_entry_id', '=', 'journal_entries.id')
            ->join('accounts', 'journal_lines.account_id', '=', 'accounts.id')
            ->where('accounts.type', 'expense')
            ->whereBetween('journal_entries.date', [$from, $to])
            ->sum('journal_lines.debit');
    }

    protected function stockValue(): float
    {
        if (! class_exists(StockService::class) || ! Schema::hasTable('stock_movements')) {
            return 0.0;
        }

        try {
            return round(app(StockService::class)->stockValue(), 2);
        } catch (\Throwable $e) {
            return 0.0;
        }
    }

    /** Outstanding receivables = issued invoices total - paid. */
    protected function outstandingReceivables(): float
    {
        if (! Schema::hasTable('invoices')) {
            return 0.0;
        }

        return (float) DB::table('invoices')
            ->whereIn('status', ['issued', 'partially_paid'])
            ->selectRaw('COALESCE(SUM(total - paid_amount), 0) as outstanding')
            ->value('outstanding');
    }

    /** Outstanding payables = issued supplier bills total - paid. */
    protected function outstandingPayables(): float
    {
        if (! Schema::hasTable('supplier_bills')) {
            return 0.0;
        }

        return (float) DB::table('supplier_bills')
            ->whereIn('status', ['issued', 'partially_paid'])
            ->selectRaw('COALESCE(SUM(total - paid_amount), 0) as outstanding')
            ->value('outstanding');
    }

    protected function lowStockCount(): int
    {
        if (! class_exists(StockService::class) || ! Schema::hasTable('products')) {
            return 0;
        }

        try {
            return app(StockService::class)->lowStockProducts()->count();
        } catch (\Throwable $e) {
            return 0;
        }
    }

    /** Most recent 5 invoices with their customer. */
    protected function recentInvoices()
    {
        if (! Schema::hasTable('invoices') || ! class_exists(\App\Models\Invoice::class)) {
            return collect();
        }

        return \App\Models\Invoice::with('customer')
            ->orderByDesc('date')
            ->orderByDesc('id')
            ->limit(5)
            ->get();
    }

    /**
     * Monthly revenue for the last 6 months (incl. current month),
     * oldest first: [['key' => '2026-07', 'label' => 'يوليو 2026', 'total' => 1234.50], ...]
     */
    protected function monthlyRevenue(): array
    {
        $months = [];
        for ($i = 5; $i >= 0; $i--) {
            $date = Carbon::now()->copy()->subMonths($i);
            $months[] = [
                'key' => $date->format('Y-m'),
                'label' => $this->arabicMonthLabel($date),
                'total' => 0.0,
            ];
        }

        if (! Schema::hasTable('invoices')) {
            return $months;
        }

        $rows = DB::table('invoices')
            ->whereIn('status', ['issued', 'partially_paid', 'paid'])
            ->where('date', '>=', Carbon::now()->copy()->subMonths(5)->startOfMonth()->format('Y-m-d'))
            ->select('date', 'total')
            ->get()
            ->groupBy(fn ($row) => substr($row->date, 0, 7))
            ->map(fn ($group) => $group->sum('total'));

        foreach ($months as &$month) {
            $month['total'] = round((float) ($rows[$month['key']] ?? 0), 2);
        }

        return $months;
    }

    protected function arabicMonthLabel(Carbon $date): string
    {
        $names = [
            1 => 'يناير', 2 => 'فبراير', 3 => 'مارس', 4 => 'أبريل',
            5 => 'مايو', 6 => 'يونيو', 7 => 'يوليو', 8 => 'أغسطس',
            9 => 'سبتمبر', 10 => 'أكتوبر', 11 => 'نوفمبر', 12 => 'ديسمبر',
        ];

        return $names[(int) $date->format('n')].' '.$date->format('Y');
    }
}
