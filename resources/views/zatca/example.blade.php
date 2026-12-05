@extends('layouts.app')

@section('title', 'مثال فاتورة إلكترونية ZATCA')

@section('content')
<div class="card">
    <h2>فاتورة إلكترونية — مثال ZATCA</h2>
    <p class="sub">فاتورة تجريبية لشركة {{ $company['name'] }} توضح رمز QR الخاص بالفوترة الإلكترونية (TLV) وفق متطلبات هيئة الزكاة والضريبة والجمارك.</p>

    <table class="table">
        <tbody>
            <tr><th>رقم الفاتورة</th><td class="num" dir="ltr">{{ $invoiceNumber }}</td></tr>
            <tr><th>التاريخ</th><td class="num" dir="ltr">{{ $date }}</td></tr>
            <tr><th>البائع</th><td>{{ $company['name'] }}</td></tr>
            <tr><th>الرقم الضريبي</th><td class="num" dir="ltr">{{ $company['vat_number'] }}</td></tr>
            <tr><th>السجل التجاري</th><td class="num" dir="ltr">{{ $company['cr'] }}</td></tr>
            <tr><th>المدينة</th><td>{{ $company['city'] }}</td></tr>
            <tr><th>الوقت (ISO8601)</th><td class="num" dir="ltr">{{ $timestamp }}</td></tr>
        </tbody>
    </table>

    <table class="table">
        <thead>
            <tr><th>البيان</th><th>القيمة</th></tr>
        </thead>
        <tbody>
            <tr><td>المجموع قبل الضريبة</td><td class="num">{{ number_format($subtotal, 2) }} ر.س</td></tr>
            <tr><td>ضريبة القيمة المضافة (15%)</td><td class="num">{{ number_format($vatAmount, 2) }} ر.س</td></tr>
            <tr><th>الإجمالي شامل الضريبة</th><th class="num">{{ number_format($total, 2) }} ر.س</th></tr>
        </tbody>
    </table>

    @include('partials.zatca-qr', [
        'tlv' => $tlv,
        'qrSvg' => $qrSvg,
        'seller' => $company['name'],
        'vatNumber' => $company['vat_number'],
        'total' => $total,
        'vatAmount' => $vatAmount,
    ])
</div>
@endsection
