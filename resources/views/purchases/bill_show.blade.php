@extends('layouts.app')

@section('title', 'فاتورة المورد ' . $bill->number)

@section('content')
<div class="grid-kpi">
    <div class="kpi"><div class="kpi-label">إجمالي الفاتورة</div><div class="kpi-value num">{{ number_format($bill->total, 2) }} <small>ر.س</small></div></div>
    <div class="kpi green"><div class="kpi-label">المدفوع</div><div class="kpi-value num">{{ number_format($bill->paid_amount, 2) }} <small>ر.س</small></div></div>
    <div class="kpi amber"><div class="kpi-label">المتبقي</div><div class="kpi-value num">{{ number_format($bill->remaining(), 2) }} <small>ر.س</small></div></div>
</div>

<div class="card">
    <div class="card-head">
        <h2>فاتورة المورد {{ $bill->number }}</h2>
        <a href="{{ route('purchases.bills') }}" class="btn btn-outline">رجوع للفواتير</a>
    </div>

    @if($errors->any())
        <div class="alert alert-danger">
            <ul>
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <p><strong>المورد:</strong> {{ $bill->supplier->name ?? '—' }}</p>
    <p><strong>التاريخ:</strong> <span class="num">{{ $bill->date->format('Y-m-d') }}</span>
       &nbsp;|&nbsp; <strong>الاستحقاق:</strong> <span class="num">{{ $bill->due_date ? $bill->due_date->format('Y-m-d') : '—' }}</span>
       &nbsp;|&nbsp; <strong>أمر الشراء:</strong>
        @if($bill->purchaseOrder)
            <a href="{{ route('purchases.orders.show', $bill->purchaseOrder->id) }}">{{ $bill->purchaseOrder->number }}</a>
        @else
            —
        @endif
       &nbsp;|&nbsp; <strong>الحالة:</strong>
        @php $badge = ['draft' => 'badge-gray', 'issued' => 'badge-blue', 'partially_paid' => 'badge-amber', 'paid' => 'badge-green'][$bill->status] ?? 'badge-gray'; @endphp
        <span class="badge {{ $badge }}">{{ $bill->statusLabel() }}</span>
    </p>
    @if($bill->notes)
        <p><strong>ملاحظات:</strong> {{ $bill->notes }}</p>
    @endif

    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr><th>الوصف</th><th>المنتج</th><th>الكمية</th><th>سعر الوحدة</th><th>الضريبة</th><th>الإجمالي</th></tr>
            </thead>
            <tbody>
            @foreach($bill->lines as $line)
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
                <tr><th colspan="5">الإجمالي قبل الضريبة</th><th class="num">{{ number_format($bill->subtotal, 2) }} ر.س</th></tr>
                <tr><th colspan="5">ضريبة القيمة المضافة</th><th class="num">{{ number_format($bill->vat_amount, 2) }} ر.س</th></tr>
                <tr><th colspan="5">الإجمالي</th><th class="num">{{ number_format($bill->total, 2) }} ر.س</th></tr>
            </tfoot>
        </table>
    </div>

    <div style="margin-top: 1rem; display: flex; gap: 0.5rem;">
        @if($bill->status === 'draft')
            <form method="POST" action="{{ route('purchases.bills.receive', $bill->id) }}">
                @csrf
                <button type="submit" class="btn btn-primary">استلام الفاتورة (إدخال المخزون + ترحيل القيد)</button>
            </form>
        @endif
        @if(in_array($bill->status, ['issued', 'partially_paid']))
            <a href="{{ route('purchases.bills.payments.create', $bill->id) }}" class="btn btn-navy">تسجيل سداد</a>
        @endif
    </div>

    @if($bill->payments->isNotEmpty())
        <h3 style="margin-top: 1.5rem;">السدادات</h3>
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr><th>التاريخ</th><th>المبلغ</th><th>الطريقة</th><th>المرجع</th></tr>
                </thead>
                <tbody>
                @foreach($bill->payments as $payment)
                    <tr>
                        <td class="num">{{ $payment->date->format('Y-m-d') }}</td>
                        <td class="num">{{ number_format($payment->amount, 2) }} ر.س</td>
                        <td>{{ $payment->methodLabel() }}</td>
                        <td>{{ $payment->reference ?? '—' }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
@endsection
