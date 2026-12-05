<?php

namespace App\Http\Controllers;

use App\Services\ReportService;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ReportsController extends Controller
{
    public function __construct(protected ReportService $reports)
    {
    }

    /**
     * فترة التقرير من الطلب: شهر (YYYY-MM) أو نطاق تاريخي؛ الافتراضي الشهر الحالي.
     *
     * @return array{from: Carbon, to: Carbon, month: ?string}
     */
    protected function period(Request $request): array
    {
        $request->validate([
            'month' => ['nullable', 'date_format:Y-m'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        if ($request->filled('from') && $request->filled('to')) {
            return [
                'from' => Carbon::parse($request->input('from'))->startOfDay(),
                'to' => Carbon::parse($request->input('to'))->endOfDay(),
                'month' => null,
            ];
        }

        $month = $request->input('month') ?? now()->format('Y-m');
        $start = Carbon::createFromFormat('Y-m', $month)->startOfMonth();

        return ['from' => $start, 'to' => $start->copy()->endOfMonth(), 'month' => $month];
    }

    protected function csvResponse(string $csv, string $filename): Response
    {
        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ]);
    }

    public function cashFlow(Request $request): View
    {
        $period = $this->period($request);
        $report = $this->reports->cashFlow($period['from'], $period['to']);

        return view('reports.cash_flow', [
            'report' => $report,
            'from' => $report['from'],
            'to' => $report['to'],
            'month' => $period['month'],
        ]);
    }

    public function cashFlowCsv(Request $request): Response
    {
        $period = $this->period($request);
        $report = $this->reports->cashFlow($period['from'], $period['to']);

        $rows = [];
        foreach ($report['sections'] as $section) {
            foreach ($section['rows'] as $row) {
                $rows[] = [$section['label'], $row['code'], $row['name'], number_format($row['inflow'], 2, '.', ''), number_format($row['outflow'], 2, '.', ''), number_format($row['net'], 2, '.', '')];
            }
            $rows[] = [$section['label'], '', 'إجمالي '.$section['label'], number_format($section['inflow'], 2, '.', ''), number_format($section['outflow'], 2, '.', ''), number_format($section['net'], 2, '.', '')];
        }
        $rows[] = ['رصيد أول الفترة', '', '', '', '', number_format($report['opening'], 2, '.', '')];
        $rows[] = ['صافي التدفق النقدي', '', '', '', '', number_format($report['net_change'], 2, '.', '')];
        $rows[] = ['رصيد آخر الفترة', '', '', '', '', number_format($report['closing'], 2, '.', '')];

        return $this->csvResponse(
            ReportService::toCsv(['القسم', 'الكود', 'الحساب', 'تدفق داخل (ر.س)', 'تدفق خارج (ر.س)', 'الصافي (ر.س)'], $rows),
            "cash-flow-{$report['from']}-to-{$report['to']}.csv"
        );
    }

    public function receivablesAging(Request $request): View
    {
        $request->validate(['as_of' => ['nullable', 'date']]);
        $asOf = $request->filled('as_of') ? Carbon::parse($request->input('as_of')) : now();

        return view('reports.receivables_aging', [
            'aging' => $this->reports->receivablesAging($asOf),
        ]);
    }

    public function receivablesAgingCsv(Request $request): Response
    {
        $request->validate(['as_of' => ['nullable', 'date']]);
        $asOf = $request->filled('as_of') ? Carbon::parse($request->input('as_of')) : now();
        $aging = $this->reports->receivablesAging($asOf);

        $rows = [];
        foreach ($aging['rows'] as $row) {
            $rows[] = array_merge(
                [$row['party_name']],
                array_map(fn ($b) => number_format($row['buckets'][$b], 2, '.', ''), array_keys($aging['buckets'])),
                [number_format($row['total'], 2, '.', '')]
            );
        }
        $rows[] = array_merge(
            ['الإجمالي'],
            array_map(fn ($b) => number_format($aging['totals'][$b], 2, '.', ''), array_keys($aging['buckets'])),
            [number_format($aging['total'], 2, '.', '')]
        );

        return $this->csvResponse(
            ReportService::toCsv(array_merge(['العميل'], array_values($aging['buckets']), ['الإجمالي (ر.س)']), $rows),
            "receivables-aging-{$aging['as_of']}.csv"
        );
    }

    public function payablesAging(Request $request): View
    {
        $request->validate(['as_of' => ['nullable', 'date']]);
        $asOf = $request->filled('as_of') ? Carbon::parse($request->input('as_of')) : now();

        return view('reports.payables_aging', [
            'aging' => $this->reports->payablesAging($asOf),
        ]);
    }

    public function payablesAgingCsv(Request $request): Response
    {
        $request->validate(['as_of' => ['nullable', 'date']]);
        $asOf = $request->filled('as_of') ? Carbon::parse($request->input('as_of')) : now();
        $aging = $this->reports->payablesAging($asOf);

        $rows = [];
        foreach ($aging['rows'] as $row) {
            $rows[] = array_merge(
                [$row['party_name']],
                array_map(fn ($b) => number_format($row['buckets'][$b], 2, '.', ''), array_keys($aging['buckets'])),
                [number_format($row['total'], 2, '.', '')]
            );
        }
        $rows[] = array_merge(
            ['الإجمالي'],
            array_map(fn ($b) => number_format($aging['totals'][$b], 2, '.', ''), array_keys($aging['buckets'])),
            [number_format($aging['total'], 2, '.', '')]
        );

        return $this->csvResponse(
            ReportService::toCsv(array_merge(['المورد'], array_values($aging['buckets']), ['الإجمالي (ر.س)']), $rows),
            "payables-aging-{$aging['as_of']}.csv"
        );
    }
}
