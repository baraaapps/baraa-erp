@extends('layouts.app')

@section('title', 'أمر الشراء ' . $order->number)

@section('content')
<div class="card">
    <div class="card-head">
        <h2>أمر الشراء {{ $order->number }}</h2>
        <a href="{{ route('purchases.orders') }}" class="btn btn-outline">رجوع لأوامر الشراء</a>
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

    <p><strong>المورد:</strong> {{ $order->supplier->name ?? '—' }}</p>
    <p><strong>التاريخ:</strong> <span class="num">{{ $order->date->format('Y-m-d') }}</span>
       &nbsp;|&nbsp; <strong>التاريخ المتوقع:</strong> <span class="num">{{ $order->expected_date ? $order->expected_date->format('Y-m-d') : '—' }}</span>
       &nbsp;|&nbsp; <strong>الحالة:</strong>
        @php $badge = ['draft' => 'badge-gray', 'ordered' => 'badge-blue', 'received' => 'badge-green', 'cancelled' => 'badge-red'][$order->status] ?? 'badge-gray'; @endphp
        <span class="badge {{ $badge }}">{{ $order->statusLabel() }}</span>
    </p>
    @if($order->notes)
        <p><strong>ملاحظات:</strong> {{ $order->notes }}</p>
    @endif

    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr><th>الوصف</th><th>المنتج</th><th>الكمية</th><th>سعر الوحدة</th><th>المستلم</th><th>الإجمالي</th></tr>
            </thead>
            <tbody>
            @foreach($order->lines as $line)
                <tr>
                    <td>{{ $line->description }}</td>
                    <td>{{ $line->product->name ?? '—' }}</td>
                    <td class="num">{{ $line->quantity }}</td>
                    <td class="num">{{ number_format($line->unit_price, 2) }} ر.س</td>
                    <td class="num">{{ $line->received_quantity }}</td>
                    <td class="num">{{ number_format($line->quantity * $line->unit_price, 2) }} ر.س</td>
                </tr>
            @endforeach
            </tbody>
            <tfoot>
                <tr><th colspan="5">الإجمالي قبل الضريبة</th><th class="num">{{ number_format($order->subtotal, 2) }} ر.س</th></tr>
                <tr><th colspan="5">ضريبة القيمة المضافة (15%)</th><th class="num">{{ number_format($order->vat_amount, 2) }} ر.س</th></tr>
                <tr><th colspan="5">الإجمالي</th><th class="num">{{ number_format($order->total, 2) }} ر.س</th></tr>
            </tfoot>
        </table>
    </div>

    @if($order->status !== 'received' && $order->status !== 'cancelled')
        <form method="POST" action="{{ route('purchases.orders.to-bill', $order->id) }}" style="margin-top: 1rem;">
            @csrf
            <button type="submit" class="btn btn-primary">تحويل إلى فاتورة مورد</button>
        </form>
    @endif

    @if($order->bills->isNotEmpty())
        <h3 style="margin-top: 1.5rem;">الفواتير المرتبطة</h3>
        <ul>
            @foreach($order->bills as $bill)
                <li><a href="{{ route('purchases.bills.show', $bill->id) }}">{{ $bill->number }}</a> — {{ $bill->statusLabel() }} — <span class="num">{{ number_format($bill->total, 2) }} ر.س</span></li>
            @endforeach
        </ul>
    @endif
</div>
@endsection
