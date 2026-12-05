<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\SupplierBill;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * خدمة التقارير (v1.2) — قائمة التدفقات النقدية، وأعمار الذمم
 * (العملاء والموردين)، وتصدير CSV.
 *
 * لا تعتمد على أي API خارجي؛ كل الأرقام مشتقة من القيود اليومية
 * والفواتير وفواتير الموردين في قاعدة البيانات.
 */
class ReportService
{
    /** أكواد حسابات النقدية: الصندوق والبنك. */
    public const CASH_CODES = ['1010', '1020'];

    public const SECTION_LABELS = [
        'operating' => 'الأنشطة التشغيلية',
        'investing' => 'الأنشطة الاستثمارية',
        'financing' => 'الأنشطة التمويلية',
    ];

    public const BUCKETS = [
        'current' => 'غير مستحق',
        '1_30' => '1–30 يوم',
        '31_60' => '31–60 يوم',
        '61_90' => '61–90 يوم',
        '90plus' => 'أكثر من 90 يوم',
    ];

    /**
     * تصنيف الحساب المقابل إلى قسم من أقسام التدفق النقدي.
     * أصول ثابتة (1050) → استثماري، حقوق ملكية (3010/3020) → تمويلي،
     * وكل ما عداه (إيرادات، مصروفات، عملاء، موردون، ضريبة…) → تشغيلي.
     */
    public static function sectionForCode(string $code): string
    {
        return match (true) {
            str_starts_with($code, '105') => 'investing',
            in_array($code, ['3010', '3020'], true) => 'financing',
            default => 'operating',
        };
    }

    /**
     * قائمة التدفقات النقدية لفترة.
     *
     * المنطق: كل سطر قيد على حساب نقدي (1010/1020) في الفترة يُوزَّع على
     * الأقسام حسب الحسابات غير النقدية في القيد نفسه (تناسبيًا مع مبالغها
     * المطلقة). الرصيد الافتتاحي = رصيد النقدية قبل بداية الفترة،
     * والرصيد الختامي = الافتتاحي + صافي التدفق، ويجب أن يساوي رصيد
     * حسابي النقدية حتى نهاية الفترة (تسوية `reconciled`).
     *
     * @return array{from: string, to: string, opening: float, net_change: float, closing: float, balance_as_of_to: float, reconciled: bool, total_inflow: float, total_outflow: float, sections: array<string, array{label: string, rows: array<int, array{code: string, name: string, inflow: float, outflow: float, net: float}>, inflow: float, outflow: float, net: float}>}
     */
    public function cashFlow(Carbon $from, Carbon $to): array
    {
        $from = $from->copy()->startOfDay();
        $to = $to->copy()->endOfDay();

        $cashIds = \App\Models\Account::whereIn('code', self::CASH_CODES)->pluck('id')->all();

        $opening = round((float) JournalLine::whereIn('account_id', $cashIds)
            ->whereHas('entry', fn ($q) => $q->where('date', '<', $from->toDateString()))
            ->sum(DB::raw('debit - credit')), 2);

        $sections = [];
        foreach (self::SECTION_LABELS as $key => $label) {
            $sections[$key] = ['label' => $label, 'rows' => [], 'inflow' => 0.0, 'outflow' => 0.0, 'net' => 0.0];
        }

        $entries = JournalEntry::with('lines.account')
            ->whereBetween('date', [$from->toDateString(), $to->toDateString()])
            ->orderBy('date')
            ->get();

        foreach ($entries as $entry) {
            $cashNet = 0.0;
            $counterparts = [];

            foreach ($entry->lines as $line) {
                if (in_array($line->account_id, $cashIds, true)) {
                    $cashNet = round($cashNet + (float) $line->debit - (float) $line->credit, 2);
                } else {
                    $counterparts[] = $line;
                }
            }

            if ($cashNet === 0.0 || $counterparts === []) {
                continue;
            }

            $totalAbs = 0.0;
            foreach ($counterparts as $line) {
                $totalAbs += abs((float) $line->debit - (float) $line->credit);
            }
            if ($totalAbs == 0.0) {
                continue;
            }

            foreach ($counterparts as $line) {
                $weight = abs((float) $line->debit - (float) $line->credit) / $totalAbs;
                $share = round($cashNet * $weight, 2);
                if ($share === 0.0) {
                    continue;
                }

                $section = self::sectionForCode($line->account->code);
                $key = $line->account->code;

                if (! isset($sections[$section]['rows'][$key])) {
                    $sections[$section]['rows'][$key] = [
                        'code' => $line->account->code,
                        'name' => $line->account->name,
                        'inflow' => 0.0,
                        'outflow' => 0.0,
                        'net' => 0.0,
                    ];
                }

                if ($share > 0) {
                    $sections[$section]['rows'][$key]['inflow'] = round($sections[$section]['rows'][$key]['inflow'] + $share, 2);
                } else {
                    $sections[$section]['rows'][$key]['outflow'] = round($sections[$section]['rows'][$key]['outflow'] + abs($share), 2);
                }
                $sections[$section]['rows'][$key]['net'] = round(
                    $sections[$section]['rows'][$key]['inflow'] - $sections[$section]['rows'][$key]['outflow'], 2
                );
            }
        }

        $netChange = 0.0;
        $totalInflow = 0.0;
        $totalOutflow = 0.0;

        foreach ($sections as $key => $section) {
            $inflow = 0.0;
            $outflow = 0.0;
            foreach ($section['rows'] as $row) {
                $inflow = round($inflow + $row['inflow'], 2);
                $outflow = round($outflow + $row['outflow'], 2);
            }
            $sections[$key]['rows'] = array_values($section['rows']);
            $sections[$key]['inflow'] = $inflow;
            $sections[$key]['outflow'] = $outflow;
            $sections[$key]['net'] = round($inflow - $outflow, 2);
            $netChange = round($netChange + $sections[$key]['net'], 2);
            $totalInflow = round($totalInflow + $inflow, 2);
            $totalOutflow = round($totalOutflow + $outflow, 2);
        }

        $closing = round($opening + $netChange, 2);

        $balanceAsOfTo = round((float) JournalLine::whereIn('account_id', $cashIds)
            ->whereHas('entry', fn ($q) => $q->where('date', '<=', $to->toDateString()))
            ->sum(DB::raw('debit - credit')), 2);

        return [
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'opening' => $opening,
            'net_change' => $netChange,
            'closing' => $closing,
            'balance_as_of_to' => $balanceAsOfTo,
            'reconciled' => $closing === $balanceAsOfTo,
            'total_inflow' => $totalInflow,
            'total_outflow' => $totalOutflow,
            'sections' => $sections,
        ];
    }

    /**
     * أعمار الذمم المدينة (العملاء): الأرصدة المستحقة مفتوحة حسب عمر التأخر.
     *
     * @return array{as_of: string, buckets: array<string, string>, rows: array<int, array{party_id: int, party_name: string, buckets: array<string, float>, total: float, documents: array<int, array{number: string, date: string, due_date: ?string, total: float, remaining: float, days_overdue: int, bucket: string}>}>, totals: array<string, float>, total: float, overdue_total: float}
     */
    public function receivablesAging(?Carbon $asOf = null): array
    {
        $asOf = ($asOf ?? now())->copy()->startOfDay();

        $invoices = Invoice::with('customer')
            ->whereIn('status', ['issued', 'partially_paid', 'overdue'])
            ->orderBy('due_date')
            ->get()
            ->filter(fn (Invoice $i) => $i->remaining() > 0);

        return $this->buildAging($asOf, $invoices, fn (Invoice $i) => $i->customer?->id, fn (Invoice $i) => $i->customer?->name ?? '—');
    }

    /**
     * أعمار الذمم الدائنة (الموردون): نفس منطق أعمار العملاء على فواتير الموردين.
     */
    public function payablesAging(?Carbon $asOf = null): array
    {
        $asOf = ($asOf ?? now())->copy()->startOfDay();

        $bills = SupplierBill::with('supplier')
            ->whereIn('status', ['issued', 'partially_paid'])
            ->orderBy('due_date')
            ->get()
            ->filter(fn (SupplierBill $b) => $b->remaining() > 0);

        return $this->buildAging($asOf, $bills, fn (SupplierBill $b) => $b->supplier?->id, fn (SupplierBill $b) => $b->supplier?->name ?? '—');
    }

    /**
     * تصنيف مستند واحد في فئة عمرية حسب أيام التأخر عن تاريخ الاستحقاق.
     * بدون تاريخ استحقاق يُستخدم تاريخ المستند.
     */
    public static function bucketFor(int $daysOverdue): string
    {
        return match (true) {
            $daysOverdue <= 0 => 'current',
            $daysOverdue <= 30 => '1_30',
            $daysOverdue <= 60 => '31_60',
            $daysOverdue <= 90 => '61_90',
            default => '90plus',
        };
    }

    /** @param \Illuminate\Support\Collection<int, Invoice|SupplierBill> $documents */
    protected function buildAging(Carbon $asOf, $documents, callable $partyId, callable $partyName): array
    {
        $rows = [];
        $totals = array_fill_keys(array_keys(self::BUCKETS), 0.0);
        $grandTotal = 0.0;

        foreach ($documents as $doc) {
            $due = $doc->due_date ? Carbon::parse($doc->due_date)->startOfDay() : Carbon::parse($doc->date)->startOfDay();
            $daysOverdue = (int) floor(($asOf->timestamp - $due->timestamp) / 86400);
            $bucket = self::bucketFor($daysOverdue);
            $remaining = $doc->remaining();

            $id = $partyId($doc);
            if (! isset($rows[$id])) {
                $rows[$id] = [
                    'party_id' => $id,
                    'party_name' => $partyName($doc),
                    'buckets' => array_fill_keys(array_keys(self::BUCKETS), 0.0),
                    'total' => 0.0,
                    'documents' => [],
                ];
            }

            $rows[$id]['buckets'][$bucket] = round($rows[$id]['buckets'][$bucket] + $remaining, 2);
            $rows[$id]['total'] = round($rows[$id]['total'] + $remaining, 2);
            $rows[$id]['documents'][] = [
                'number' => $doc->number,
                'date' => Carbon::parse($doc->date)->toDateString(),
                'due_date' => $doc->due_date ? Carbon::parse($doc->due_date)->toDateString() : null,
                'total' => round((float) $doc->total, 2),
                'remaining' => $remaining,
                'days_overdue' => $daysOverdue,
                'bucket' => $bucket,
            ];

            $totals[$bucket] = round($totals[$bucket] + $remaining, 2);
            $grandTotal = round($grandTotal + $remaining, 2);
        }

        $overdueTotal = round($grandTotal - $totals['current'], 2);

        return [
            'as_of' => $asOf->toDateString(),
            'buckets' => self::BUCKETS,
            'rows' => array_values($rows),
            'totals' => $totals,
            'total' => $grandTotal,
            'overdue_total' => $overdueTotal,
        ];
    }

    /**
     * توليد CSV متوافق مع Excel: BOM في UTF-8 حتى تفتح العربية سليمة.
     *
     * @param  array<int, string>  $headers
     * @param  array<int, array<int, mixed>>  $rows
     */
    public static function toCsv(array $headers, array $rows): string
    {
        $handle = fopen('php://temp', 'r+');
        fwrite($handle, "\xEF\xBB\xBF");
        fputcsv($handle, $headers);

        foreach ($rows as $row) {
            fputcsv($handle, array_map(fn ($v) => $v === null ? '' : (string) $v, $row));
        }

        rewind($handle);
        $csv = stream_get_contents($handle);
        fclose($handle);

        return $csv;
    }
}
