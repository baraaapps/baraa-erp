@extends('layouts.app')

@section('title', 'الفاتورة '.$invoice->number)

@section('content')
<div class="card">
    <div class="card-head">
        <div>
            <h2>فاتورة {{ $invoice->number }}</h2>
            <p class="sub">
                {{ $invoice->customer->name ?? '—' }}
                — {{ $invoice->date->format('Y-m-d') }}
                — الاستحقاق {{ $invoice->due_date?->format('Y-m-d') ?? '—' }}
                @if($invoice->quotation) — من عرض السعر {{ $invoice->quotation->number }} @endif
            </p>
        </div>
        <span class="badge {{ \App\Http\Controllers\SalesController::invoiceStatusBadge($invoice->status) }}">{{ \App\Http\Controllers\SalesController::invoiceStatusLabel($invoice->status) }}</span>
    </div>

    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>البيان</th>
                    <th>المنتج</th>
                    <th>الكمية</th>
                    <th>سعر الوحدة</th>
                    <th>الضريبة %</th>
                    <th>صافي البند</th>
                </tr>
            </thead>
            <tbody>
                @foreach($invoice->lines as $line)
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
                <tr><td colspan="5">الصافي</td><td class="num">{{ number_format($invoice->subtotal, 2) }} ر.س</td></tr>
                <tr><td colspan="5">ضريبة القيمة المضافة (15%)</td><td class="num">{{ number_format($invoice->vat_amount, 2) }} ر.س</td></tr>
                <tr><td colspan="5">الإجمالي</td><td class="num">{{ number_format($invoice->total, 2) }} ر.س</td></tr>
                <tr><td colspan="5">المدفوع</td><td class="num">{{ number_format($invoice->paid_amount, 2) }} ر.س</td></tr>
                <tr><td colspan="5">المتبقي</td><td class="num">{{ number_format($invoice->remaining(), 2) }} ر.س</td></tr>
            </tfoot>
        </table>
    </div>

    @if($invoice->notes)
        <p class="mt"><span class="muted">ملاحظات:</span> {{ $invoice->notes }}</p>
    @endif

    <div class="mt">
        @if($invoice->status === 'draft')
            <form method="POST" action="{{ route('sales.invoices.issue', $invoice) }}" style="display:inline">
                @csrf
                <button type="submit" class="btn btn-primary">إصدار الفاتورة</button>
            </form>
        @endif
        @if(in_array($invoice->status, ['issued', 'partially_paid'], true) && $invoice->remaining() > 0)
            <a href="{{ route('sales.invoices.payments.create', $invoice) }}" class="btn btn-navy">تسجيل دفعة</a>
        @endif
        <a href="{{ route('sales.invoices') }}" class="btn">عودة للفواتير</a>
    </div>
</div>

@if($invoice->payments->isNotEmpty())
<div class="card">
    <h2>الدفعات</h2>
    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr><th>التاريخ</th><th>المبلغ</th><th>الطريقة</th><th>المرجع</th></tr>
            </thead>
            <tbody>
                @foreach($invoice->payments as $payment)
                    <tr>
                        <td class="num">{{ $payment->date->format('Y-m-d') }}</td>
                        <td class="num">{{ number_format($payment->amount, 2) }} ر.س</td>
                        <td>{{ ['cash' => 'نقدي', 'bank' => 'بنكي', 'transfer' => 'تحويل', 'mada' => 'مدى'][$payment->method] ?? $payment->method }}</td>
                        <td>{{ $payment->reference ?? '—' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
@endif

@if($invoice->zatca_qr)
<div class="card">
    <h2>الفاتورة الإلكترونية (ZATCA)</h2>
    @if(View::exists('partials.zatca-qr'))
        @include('partials.zatca-qr', ['tlv' => $invoice->zatca_qr, 'qrSvg' => $qrSvg, 'total' => (float) $invoice->total, 'vatAmount' => (float) $invoice->vat_amount])
    @else
        <div class="qr-box">
            <strong>رمز QR — TLV (Base64)</strong>
            <p class="small muted">جزء ZATCA لم يُركَّب بعد؛ يُعرض نص TLV الخام إلى حين توفره.</p>
            <code>{{ $invoice->zatca_qr }}</code>
        </div>
    @endif
</div>
@endif
@endsection
