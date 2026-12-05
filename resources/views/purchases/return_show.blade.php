@extends('layouts.app')

@section('title', 'إشعار مدين '.$return->number)

@section('content')
<div class="card doc">
    <div class="doc-head">
        <div>
            <h2>إشعار مدين — Debit Note</h2>
            <p class="sub">{{ config('erp.company.name') }} — {{ config('erp.company.city') }} — الرقم الضريبي {{ config('erp.company.vat_number') }}</p>
        </div>
        <div class="doc-num">
            <span class="badge badge-turq">{{ $return->number }}</span>
            <span class="num">{{ $return->date->format('Y-m-d') }}</span>
        </div>
    </div>

    <div class="grid-2">
        <p><strong>المورد:</strong> {{ $return->supplier->name ?? '—' }}<br>
            <span class="muted">{{ $return->supplier->city ?? '' }} {{ $return->supplier->vat_number ? '— الرقم الضريبي '.$return->supplier->vat_number : '' }}</span></p>
        <p><strong>عن فاتورة المورد الأصلية:</strong>
            <a href="{{ route('purchases.bills.show', $return->bill) }}">{{ $return->bill->number ?? '—' }}</a><br>
            <span class="muted">بتاريخ {{ $return->bill->date->format('Y-m-d') ?? '—' }} — إجماليها {{ number_format($return->bill->total ?? 0, 2) }} ر.س</span></p>
    </div>

    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>البيان</th>
                    <th>المنتج</th>
                    <th>الكمية المرتجعة</th>
                    <th>سعر الوحدة</th>
                    <th>الضريبة %</th>
                    <th>صافي البند</th>
                </tr>
            </thead>
            <tbody>
                @foreach($return->lines as $line)
                    <tr>
                        <td>{{ $line->description }}</td>
                        <td>{{ $line->product->name ?? '—' }}</td>
                        <td class="num">{{ $line->quantity }}</td>
                        <td class="num">{{ number_format($line->unit_price, 2) }} ر.س</td>
                        <td class="num">{{ number_format($line->vat_rate, 2) }}%</td>
                        <td class="num">{{ number_format($line->line_total, 2) }} ر.س</td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot>
                <tr><td colspan="5">الصافي</td><td class="num">{{ number_format($return->subtotal, 2) }} ر.س</td></tr>
                <tr><td colspan="5">ضريبة القيمة المضافة (15%)</td><td class="num">{{ number_format($return->vat_amount, 2) }} ر.س</td></tr>
                <tr><td colspan="5"><strong>إجمالي الإشعار المدين</strong></td><td class="num"><strong>{{ number_format($return->total, 2) }} ر.س</strong></td></tr>
            </tfoot>
        </table>
    </div>

    <p class="muted small">هذا الإشعار يُخرج البضاعة المذكورة من المخزون ويُخفّض رصيد المورد بمبلغ {{ number_format($return->total, 2) }} ر.س، مع قيد عكسي متوازن (مدين الموردون / دائن المخزون والضريبة المدخلة).</p>

    @if($return->notes)
        <p class="mt"><span class="muted">ملاحظات:</span> {{ $return->notes }}</p>
    @endif

    <div class="report-actions no-print mt">
        <button type="button" class="btn btn-primary" onclick="window.print()">🖨️ طباعة الإشعار</button>
        <a href="{{ route('purchases.returns') }}" class="btn">عودة للمرتجعات</a>
        <a href="{{ route('purchases.bills.show', $return->bill) }}" class="btn">فاتورة المورد الأصلية</a>
    </div>
</div>
@endsection
