@extends('layouts.app')

@section('title', 'قائمة الدخل')

@section('content')
<div class="card">
    <div class="card-head">
        <h2>قائمة الدخل — سنة {{ $year }}</h2>
    </div>
    <div class="report-actions no-print">
        <button type="button" class="btn btn-navy" onclick="window.print()">🖨️ طباعة التقرير</button>
        <a href="{{ route('reports.profit-loss.csv') }}" class="btn btn-outline">⬇️ تنزيل CSV (Excel)</a>
    </div>

    <h3>الإيرادات</h3>
    <div class="table-wrap">
        <table class="table">
            <tbody>
                @foreach($revenue as $row)
                    <tr>
                        <td class="num">{{ $row['code'] }}</td>
                        <td>{{ $row['name'] }}</td>
                        <td class="num">{{ number_format($row['balance'], 2) }}</td>
                    </tr>
                @endforeach
                <tr>
                    <th colspan="2">إجمالي الإيرادات</th>
                    <th class="num">{{ number_format($totalRevenue, 2) }}</th>
                </tr>
            </tbody>
        </table>
    </div>

    <h3>المصروفات</h3>
    <div class="table-wrap">
        <table class="table">
            <tbody>
                @foreach($expenses as $row)
                    <tr>
                        <td class="num">{{ $row['code'] }}</td>
                        <td>{{ $row['name'] }}</td>
                        <td class="num">{{ number_format($row['balance'], 2) }}</td>
                    </tr>
                @endforeach
                <tr>
                    <th colspan="2">إجمالي المصروفات</th>
                    <th class="num">{{ number_format($totalExpenses, 2) }}</th>
                </tr>
            </tbody>
        </table>
    </div>

    <div class="grid-kpi">
        <div class="kpi">
            <span class="kpi-label">صافي الدخل</span>
            <span class="kpi-value {{ $netIncome >= 0 ? 'green' : 'red' }}">{{ number_format($netIncome, 2) }} <small>ر.س</small></span>
        </div>
    </div>
</div>
@endsection
