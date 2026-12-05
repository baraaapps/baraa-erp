@extends('layouts.app')

@section('title', 'فواتير الموردين')

@section('content')
<div class="card">
    <div class="card-head">
        <h2>فواتير الموردين</h2>
        <a href="{{ route('purchases.orders.create') }}" class="btn btn-primary">+ أمر شراء جديد</a>
    </div>

    @if($bills->isEmpty())
        <p class="empty">لا توجد فواتير موردين بعد — أنشئ أمر شراء ثم حوّله إلى فاتورة.</p>
    @else
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr><th>الرقم</th><th>المورد</th><th>أمر الشراء</th><th>التاريخ</th><th>الإجمالي</th><th>المدفوع</th><th>المتبقي</th><th>الحالة</th><th></th></tr>
                </thead>
                <tbody>
                @foreach($bills as $bill)
                    <tr>
                        <td class="num">{{ $bill->number }}</td>
                        <td>{{ $bill->supplier->name ?? '—' }}</td>
                        <td class="num">{{ $bill->purchase_order_id ? $bill->purchaseOrder->number ?? '—' : '—' }}</td>
                        <td class="num">{{ $bill->date->format('Y-m-d') }}</td>
                        <td class="num">{{ number_format($bill->total, 2) }} ر.س</td>
                        <td class="num">{{ number_format($bill->paid_amount, 2) }} ر.س</td>
                        <td class="num">{{ number_format($bill->remaining(), 2) }} ر.س</td>
                        <td>
                            @php
                                $badge = ['draft' => 'badge-gray', 'issued' => 'badge-blue', 'partially_paid' => 'badge-amber', 'paid' => 'badge-green'][$bill->status] ?? 'badge-gray';
                            @endphp
                            <span class="badge {{ $badge }}">{{ $bill->statusLabel() }}</span>
                        </td>
                        <td><a href="{{ route('purchases.bills.show', $bill->id) }}" class="btn btn-sm btn-outline">عرض</a></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
@endsection
