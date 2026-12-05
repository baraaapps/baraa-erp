@extends('layouts.app')

@section('title', 'ميزان المراجعة')

@section('content')
<div class="card">
    <div class="card-head">
        <h2>ميزان المراجعة</h2>
        @if($totalDebit === $totalCredit)
            <span class="badge badge-green">متوازن</span>
        @else
            <span class="badge badge-red">غير متوازن</span>
        @endif
    </div>
    <div class="report-actions no-print">
        <button type="button" class="btn btn-navy" onclick="window.print()">🖨️ طباعة التقرير</button>
        <a href="{{ route('reports.trial-balance.csv') }}" class="btn btn-outline">⬇️ تنزيل CSV (Excel)</a>
    </div>
    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>الكود</th>
                    <th>اسم الحساب</th>
                    <th>النوع</th>
                    <th>مدين (ر.س)</th>
                    <th>دائن (ر.س)</th>
                </tr>
            </thead>
            <tbody>
                @foreach($rows as $row)
                    <tr>
                        <td class="num">{{ $row['code'] }}</td>
                        <td class="strong">{{ $row['name'] }}</td>
                        <td><span class="badge badge-turq">{{ \App\Models\Account::TYPES[$row['type']] ?? $row['type'] }}</span></td>
                        <td class="num">{{ number_format($row['debit'], 2) }}</td>
                        <td class="num">{{ number_format($row['credit'], 2) }}</td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot>
                <tr>
                    <th colspan="3">الإجمالي</th>
                    <th class="num">{{ number_format($totalDebit, 2) }}</th>
                    <th class="num">{{ number_format($totalCredit, 2) }}</th>
                </tr>
            </tfoot>
        </table>
    </div>
</div>
@endsection
