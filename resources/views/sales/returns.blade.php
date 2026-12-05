@extends('layouts.app')

@section('title', 'مرتجعات المبيعات — الإشعارات الدائنة')

@section('content')
<div class="card">
    <div class="card-head">
        <div>
            <h2>مرتجعات المبيعات — الإشعارات الدائنة</h2>
            <p class="sub">كل مرتجع هو إشعار دائن مرقّم يعيد البضاعة للمخزون ويُخفّض رصيد العميل.</p>
        </div>
        @if(auth()->user()?->hasPermission('sales.manage'))
            <a href="{{ route('sales.returns.create') }}" class="btn btn-primary">+ مرتجع جديد</a>
        @endif
    </div>

    @if($returns->isEmpty())
        <p class="muted">لا توجد مرتجعات بعد.</p>
    @else
    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>الإشعار الدائن</th>
                    <th>التاريخ</th>
                    <th>الفاتورة الأصلية</th>
                    <th>العميل</th>
                    <th>الصافي</th>
                    <th>الضريبة</th>
                    <th>الإجمالي</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @foreach($returns as $ret)
                    <tr>
                        <td><a href="{{ route('sales.returns.show', $ret) }}">{{ $ret->number }}</a></td>
                        <td class="num">{{ $ret->date->format('Y-m-d') }}</td>
                        <td><a href="{{ route('sales.invoices.show', $ret->invoice) }}">{{ $ret->invoice->number ?? '—' }}</a></td>
                        <td>{{ $ret->customer->name ?? '—' }}</td>
                        <td class="num">{{ number_format($ret->subtotal, 2) }} ر.س</td>
                        <td class="num">{{ number_format($ret->vat_amount, 2) }} ر.س</td>
                        <td class="num"><strong>{{ number_format($ret->total, 2) }} ر.س</strong></td>
                        <td><a href="{{ route('sales.returns.show', $ret) }}" class="btn btn-sm">عرض الإشعار</a></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    @endif
</div>
@endsection
