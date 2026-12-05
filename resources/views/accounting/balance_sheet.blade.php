@extends('layouts.app')

@section('title', 'الميزانية العمومية')

@section('content')
<div class="card">
    <div class="card-head">
        <h2>الميزانية العمومية</h2>
        @if($balanced)
            <span class="badge badge-green">متوازنة</span>
        @else
            <span class="badge badge-red">غير متوازنة</span>
        @endif
    </div>
    <div class="report-actions no-print">
        <button type="button" class="btn btn-navy" onclick="window.print()">🖨️ طباعة التقرير</button>
        <a href="{{ route('reports.balance-sheet.csv') }}" class="btn btn-outline">⬇️ تنزيل CSV (Excel)</a>
    </div>

    <h3>الأصول</h3>
    <div class="table-wrap">
        <table class="table">
            <tbody>
                @foreach($assets as $row)
                    <tr>
                        <td class="num">{{ $row['code'] }}</td>
                        <td>{{ $row['name'] }}</td>
                        <td class="num">{{ number_format($row['balance'], 2) }}</td>
                    </tr>
                @endforeach
                <tr>
                    <th colspan="2">إجمالي الأصول</th>
                    <th class="num">{{ number_format($totalAssets, 2) }}</th>
                </tr>
                <tr>
                    <td class="num">—</td>
                    <td>صافي الأصول الثابتة (التكلفة − مجمع الإهلاك)</td>
                    <td class="num">{{ number_format($netFixedAssets, 2) }}</td>
                </tr>
            </tbody>
        </table>
    </div>

    <h3>الالتزامات</h3>
    <div class="table-wrap">
        <table class="table">
            <tbody>
                @foreach($liabilities as $row)
                    <tr>
                        <td class="num">{{ $row['code'] }}</td>
                        <td>{{ $row['name'] }}</td>
                        <td class="num">{{ number_format($row['balance'], 2) }}</td>
                    </tr>
                @endforeach
                <tr>
                    <th colspan="2">إجمالي الالتزامات</th>
                    <th class="num">{{ number_format($totalLiabilities, 2) }}</th>
                </tr>
            </tbody>
        </table>
    </div>

    <h3>حقوق الملكية</h3>
    <div class="table-wrap">
        <table class="table">
            <tbody>
                @foreach($equity as $row)
                    <tr>
                        <td class="num">{{ $row['code'] }}</td>
                        <td>{{ $row['name'] }}</td>
                        <td class="num">{{ number_format($row['balance'], 2) }}</td>
                    </tr>
                @endforeach
                <tr>
                    <td class="num">—</td>
                    <td>صافي دخل السنة الحالية</td>
                    <td class="num">{{ number_format($netIncome, 2) }}</td>
                </tr>
                <tr>
                    <th colspan="2">إجمالي الالتزامات وحقوق الملكية</th>
                    <th class="num">{{ number_format($totalLiabilitiesEquity, 2) }}</th>
                </tr>
            </tbody>
        </table>
    </div>
</div>
@endsection
