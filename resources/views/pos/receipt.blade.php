@extends('layouts.pos')

@section('title', 'إيصال '.$invoice->number)

@section('content')
<div class="receipt">
    <div class="receipt-head">
        <strong>{{ config('erp.company.name') }}</strong>
        <span>{{ config('erp.company.city') }} — المملكة العربية السعودية</span>
        <span>الرقم الضريبي: <span dir="ltr">{{ config('erp.company.vat_number') }}</span></span>
        <span>س.ت: {{ config('erp.company.cr') }}</span>
    </div>

    <h2 class="receipt-title">فاتورة مبسطة — نقاط بيع</h2>
    <div class="receipt-meta">
        <span>رقم الفاتورة: <strong class="num" dir="ltr">{{ $invoice->number }}</strong></span>
        <span>التاريخ: <strong class="num">{{ $invoice->date->format('Y-m-d H:i') }}</strong></span>
        <span>العميل: <strong>{{ $invoice->customer->name ?? 'عميل نقدي' }}</strong></span>
        <span>الكاشير: <strong>{{ auth()->user()->name ?? '—' }}</strong></span>
    </div>

    <div class="table-wrap">
        <table class="table receipt-table">
            <thead>
                <tr><th>البيان</th><th>الكمية</th><th>سعر الوحدة</th><th>الإجمالي</th></tr>
            </thead>
            <tbody>
                @foreach($invoice->lines as $line)
                    <tr>
                        <td>{{ $line->description }}</td>
                        <td class="num">{{ $line->quantity }}</td>
                        <td class="num">{{ number_format($line->netUnitPrice(), 2) }} ر.س</td>
                        <td class="num">{{ number_format($line->line_total + round($line->line_total * $line->vat_rate / 100, 2), 2) }} ر.س</td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot>
                <tr><td colspan="3">الصافي قبل الخصم</td><td class="num">{{ number_format($invoice->subtotal, 2) }} ر.س</td></tr>
                @if($invoice->discount_amount > 0)
                    <tr><td colspan="3">إجمالي الخصم</td><td class="num">− {{ number_format($invoice->discount_amount, 2) }} ر.س</td></tr>
                    <tr><td colspan="3">الصافي بعد الخصم</td><td class="num">{{ number_format($invoice->netSubtotal(), 2) }} ر.س</td></tr>
                @endif
                <tr><td colspan="3">ضريبة القيمة المضافة (15%)</td><td class="num">{{ number_format($invoice->vat_amount, 2) }} ر.س</td></tr>
                <tr><td colspan="3"><strong>الإجمالي المستحق</strong></td><td class="num"><strong>{{ number_format($invoice->total, 2) }} ر.س</strong></td></tr>
                @if($payment)
                    <tr><td colspan="3">طريقة الدفع</td><td class="num">{{ $payment->method === 'cash' ? 'نقدي 💵' : 'بطاقة (مدى) 💳' }}</td></tr>
                    @if($payment->method === 'cash')
                        <tr><td colspan="3">المبلغ المستلم</td><td class="num">{{ number_format($payment->tendered_amount ?? $payment->amount, 2) }} ر.س</td></tr>
                        <tr><td colspan="3">الباقي للعميل</td><td class="num">{{ number_format($payment->change_amount ?? 0, 2) }} ر.س</td></tr>
                    @endif
                @endif
            </tfoot>
        </table>
    </div>

    @if($invoice->zatca_qr)
        @include('partials.zatca-qr', ['tlv' => $invoice->zatca_qr, 'qrSvg' => $qrSvg, 'total' => (float) $invoice->total, 'vatAmount' => (float) $invoice->vat_amount])
    @endif

    <p class="receipt-thanks">شكرًا لتعاملكم معنا 🌿</p>

    <div class="report-actions no-print" style="text-align:center; margin-top:16px">
        <button type="button" class="btn btn-primary" onclick="window.print()">🖨️ طباعة الإيصال</button>
        <a href="{{ route('pos.index') }}" class="btn btn-outline">بيع جديد</a>
        <a href="{{ route('sales.invoices.show', $invoice) }}" class="btn btn-outline">عرض الفاتورة</a>
    </div>
</div>
@endsection
