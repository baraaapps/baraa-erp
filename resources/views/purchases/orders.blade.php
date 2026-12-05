@extends('layouts.app')

@section('title', 'أوامر الشراء')

@section('content')
<div class="card">
    <div class="card-head">
        <h2>أوامر الشراء</h2>
        <a href="{{ route('purchases.orders.create') }}" class="btn btn-primary">+ أمر شراء جديد</a>
    </div>

    @if($orders->isEmpty())
        <p class="empty">لا توجد أوامر شراء بعد.</p>
    @else
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr><th>الرقم</th><th>المورد</th><th>التاريخ</th><th>التاريخ المتوقع</th><th>الإجمالي</th><th>الحالة</th><th></th></tr>
                </thead>
                <tbody>
                @foreach($orders as $order)
                    <tr>
                        <td class="num">{{ $order->number }}</td>
                        <td>{{ $order->supplier->name ?? '—' }}</td>
                        <td class="num">{{ $order->date->format('Y-m-d') }}</td>
                        <td class="num">{{ $order->expected_date ? $order->expected_date->format('Y-m-d') : '—' }}</td>
                        <td class="num">{{ number_format($order->total, 2) }} ر.س</td>
                        <td>
                            @php
                                $badge = ['draft' => 'badge-gray', 'ordered' => 'badge-blue', 'received' => 'badge-green', 'cancelled' => 'badge-red'][$order->status] ?? 'badge-gray';
                            @endphp
                            <span class="badge {{ $badge }}">{{ $order->statusLabel() }}</span>
                        </td>
                        <td><a href="{{ route('purchases.orders.show', $order->id) }}" class="btn btn-sm btn-outline">عرض</a></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
@endsection
