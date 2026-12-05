@extends('layouts.app')

@section('title', 'أعمار الذمم المدينة — العملاء')

@section('content')
<div class="card">
    <div class="card-head">
        <h2>أعمار الذمم المدينة — العملاء</h2>
        <span class="badge badge-turq">حتى {{ $aging['as_of'] }}</span>
    </div>
    <p class="sub">الأرصدة المستحقة على العملاء موزعة حسب عمر التأخر عن تاريخ الاستحقاق (بدون تاريخ استحقاق يُستخدم تاريخ الفاتورة).</p>

    <form method="GET" action="{{ route('reports.receivables-aging') }}" class="filter-form no-print">
        <div class="form-row">
            <div class="form-group">
                <label for="as_of">حتى تاريخ</label>
                <input type="date" id="as_of" name="as_of" class="form-control" value="{{ $aging['as_of'] }}">
            </div>
        </div>
        <div class="filter-actions">
            <button type="submit" class="btn btn-primary">عرض التقرير</button>
        </div>
    </form>

    <div class="report-actions no-print">
        <button type="button" class="btn btn-navy" onclick="window.print()">🖨️ طباعة التقرير</button>
        <a href="{{ route('reports.receivables-aging.csv', ['as_of' => $aging['as_of']]) }}" class="btn btn-outline">⬇️ تنزيل CSV (Excel)</a>
    </div>

    <div class="grid-kpi">
        <div class="kpi">
            <span class="kpi-label">إجمالي المستحق على العملاء</span>
            <span class="kpi-value">{{ number_format($aging['total'], 2) }} <small>ر.س</small></span>
        </div>
        <div class="kpi amber">
            <span class="kpi-label">منها متأخر (مستحق وفات موعده)</span>
            <span class="kpi-value">{{ number_format($aging['overdue_total'], 2) }} <small>ر.س</small></span>
        </div>
        <div class="kpi red">
            <span class="kpi-label">متأخر أكثر من 90 يوم</span>
            <span class="kpi-value">{{ number_format($aging['totals']['90plus'], 2) }} <small>ر.س</small></span>
        </div>
    </div>

    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>العميل</th>
                    @foreach($aging['buckets'] as $label)
                        <th>{{ $label }} (ر.س)</th>
                    @endforeach
                    <th>الإجمالي (ر.س)</th>
                </tr>
            </thead>
            <tbody>
                @forelse($aging['rows'] as $row)
                    <tr>
                        <td class="strong">{{ $row['party_name'] }}</td>
                        @foreach(array_keys($aging['buckets']) as $key)
                            <td class="num">{{ number_format($row['buckets'][$key], 2) }}</td>
                        @endforeach
                        <td class="num strong">{{ number_format($row['total'], 2) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="empty">لا توجد أرصدة مستحقة على العملاء.</td></tr>
                @endforelse
            </tbody>
            <tfoot>
                <tr>
                    <td>الإجمالي</td>
                    @foreach(array_keys($aging['buckets']) as $key)
                        <td class="num">{{ number_format($aging['totals'][$key], 2) }}</td>
                    @endforeach
                    <td class="num">{{ number_format($aging['total'], 2) }}</td>
                </tr>
            </tfoot>
        </table>
    </div>

    <h3 class="mt">تفاصيل الفواتير المفتوحة</h3>
    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>الفاتورة</th>
                    <th>العميل</th>
                    <th>التاريخ</th>
                    <th>الاستحقاق</th>
                    <th>المتبقي (ر.س)</th>
                    <th>أيام التأخر</th>
                    <th>الفئة</th>
                </tr>
            </thead>
            <tbody>
                @foreach($aging['rows'] as $row)
                    @foreach($row['documents'] as $doc)
                        <tr>
                            <td class="num">{{ $doc['number'] }}</td>
                            <td>{{ $row['party_name'] }}</td>
                            <td class="num">{{ $doc['date'] }}</td>
                            <td class="num">{{ $doc['due_date'] ?? '—' }}</td>
                            <td class="num">{{ number_format($doc['remaining'], 2) }}</td>
                            <td class="num">{{ $doc['days_overdue'] > 0 ? $doc['days_overdue'] : '—' }}</td>
                            <td><span class="badge {{ $doc['bucket'] === 'current' ? 'badge-green' : ($doc['bucket'] === '90plus' ? 'badge-red' : 'badge-amber') }}">{{ $aging['buckets'][$doc['bucket']] }}</span></td>
                        </tr>
                    @endforeach
                @endforeach
            </tbody>
        </table>
    </div>
</div>
@endsection
