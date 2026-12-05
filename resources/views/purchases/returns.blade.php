@extends('layouts.app')

@section('title', 'مرتجعات المشتريات — الإشعارات المدينة')

@section('content')
<div class="card">
    <div class="card-head">
        <div>
            <h2>مرتجعات المشتريات — الإشعارات المدينة</h2>
            <p class="sub">كل مرتجع هو إشعار مدين مرقّم يُخرج البضاعة من المخزون ويُخفّض رصيد المورد.</p>
        </div>
        @if(auth()->user()?->hasPermission('purchases.manage'))
            <a href="{{ route('purchases.returns.create') }}" class="btn btn-primary">+ مرتجع جديد</a>
        @endif
    </div>

    @if($returns->isEmpty())
        <p class="muted">لا توجد مرتجعات بعد.</p>
    @else
    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>الإشعار المدين</th>
                    <th>التاريخ</th>
                    <th>فاتورة المورد الأصلية</th>
                    <th>المورد</th>
                    <th>الصافي</th>
                    <th>الضريبة</th>
                    <th>الإجمالي</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @foreach($returns as $ret)
                    <tr>
                        <td><a href="{{ route('purchases.returns.show', $ret) }}">{{ $ret->number }}</a></td>
                        <td class="num">{{ $ret->date->format('Y-m-d') }}</td>
                        <td><a href="{{ route('purchases.bills.show', $ret->bill) }}">{{ $ret->bill->number ?? '—' }}</a></td>
                        <td>{{ $ret->supplier->name ?? '—' }}</td>
                        <td class="num">{{ number_format($ret->subtotal, 2) }} ر.س</td>
                        <td class="num">{{ number_format($ret->vat_amount, 2) }} ر.س</td>
                        <td class="num"><strong>{{ number_format($ret->total, 2) }} ر.س</strong></td>
                        <td><a href="{{ route('purchases.returns.show', $ret) }}" class="btn btn-sm">عرض الإشعار</a></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    @endif
</div>
@endsection
