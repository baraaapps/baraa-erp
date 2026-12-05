@extends('layouts.app')

@section('title', 'قائمة التدفقات النقدية')

@section('content')
<div class="card">
    <div class="card-head">
        <h2>قائمة التدفقات النقدية</h2>
        @if($report['reconciled'])
            <span class="badge badge-green">مطابقة مع رصيد النقدية</span>
        @else
            <span class="badge badge-red">غير مطابقة</span>
        @endif
    </div>
    <p class="sub">الفترة: من {{ $from }} إلى {{ $to }} — التدفقات مشتقة من القيود اليومية على حسابي الصندوق (1010) والبنك (1020).</p>

    <form method="GET" action="{{ route('reports.cash-flow') }}" class="filter-form no-print">
        <div class="form-row">
            <div class="form-group">
                <label for="month">الشهر</label>
                <input type="month" id="month" name="month" class="form-control" value="{{ $month }}">
            </div>
            <div class="form-group">
                <label for="from">من تاريخ</label>
                <input type="date" id="from" name="from" class="form-control" value="{{ request('from') }}">
            </div>
            <div class="form-group">
                <label for="to">إلى تاريخ</label>
                <input type="date" id="to" name="to" class="form-control" value="{{ request('to') }}">
            </div>
        </div>
        <div class="filter-actions">
            <button type="submit" class="btn btn-primary">عرض التقرير</button>
            <a href="{{ route('reports.cash-flow') }}" class="btn">الشهر الحالي</a>
        </div>
    </form>

    <div class="report-actions no-print">
        <button type="button" class="btn btn-navy" onclick="window.print()">🖨️ طباعة التقرير</button>
        <a href="{{ route('reports.cash-flow.csv', request()->only(['month', 'from', 'to'])) }}" class="btn btn-outline">⬇️ تنزيل CSV (Excel)</a>
    </div>

    <div class="grid-kpi">
        <div class="kpi">
            <span class="kpi-label">رصيد النقدية أول الفترة</span>
            <span class="kpi-value">{{ number_format($report['opening'], 2) }} <small>ر.س</small></span>
        </div>
        <div class="kpi turq">
            <span class="kpi-label">صافي التدفق النقدي</span>
            <span class="kpi-value num {{ $report['net_change'] >= 0 ? 'green' : 'red' }}">{{ number_format($report['net_change'], 2) }} <small>ر.س</small></span>
            <span class="kpi-note">داخل {{ number_format($report['total_inflow'], 2) }} — خارج {{ number_format($report['total_outflow'], 2) }}</span>
        </div>
        <div class="kpi green">
            <span class="kpi-label">رصيد النقدية آخر الفترة</span>
            <span class="kpi-value">{{ number_format($report['closing'], 2) }} <small>ر.س</small></span>
            <span class="kpi-note">رصيد الصندوق + البنك حتى {{ $to }}: {{ number_format($report['balance_as_of_to'], 2) }} ر.س</span>
        </div>
    </div>

    @foreach($report['sections'] as $section)
        <h3>{{ $section['label'] }}</h3>
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>الكود</th>
                        <th>الحساب المقابل</th>
                        <th>تدفق داخل (ر.س)</th>
                        <th>تدفق خارج (ر.س)</th>
                        <th>الصافي (ر.س)</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($section['rows'] as $row)
                        <tr>
                            <td class="num">{{ $row['code'] }}</td>
                            <td>{{ $row['name'] }}</td>
                            <td class="num">{{ number_format($row['inflow'], 2) }}</td>
                            <td class="num">{{ number_format($row['outflow'], 2) }}</td>
                            <td class="num strong">{{ number_format($row['net'], 2) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="empty">لا توجد تدفقات في هذا القسم خلال الفترة.</td></tr>
                    @endforelse
                </tbody>
                <tfoot>
                    <tr>
                        <td colspan="2">صافي {{ $section['label'] }}</td>
                        <td class="num">{{ number_format($section['inflow'], 2) }}</td>
                        <td class="num">{{ number_format($section['outflow'], 2) }}</td>
                        <td class="num">{{ number_format($section['net'], 2) }}</td>
                    </tr>
                </tfoot>
            </table>
        </div>
    @endforeach

    <div class="table-wrap">
        <table class="table">
            <tbody>
                <tr>
                    <td class="strong">رصيد النقدية أول الفترة</td>
                    <td class="num strong">{{ number_format($report['opening'], 2) }}</td>
                </tr>
                <tr>
                    <td class="strong">صافي التدفق النقدي خلال الفترة</td>
                    <td class="num strong">{{ number_format($report['net_change'], 2) }}</td>
                </tr>
                <tr>
                    <td class="strong">رصيد النقدية آخر الفترة</td>
                    <td class="num strong">{{ number_format($report['closing'], 2) }}</td>
                </tr>
            </tbody>
        </table>
    </div>
</div>
@endsection
