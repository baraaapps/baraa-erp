@extends('layouts.app')

@section('title', 'عروض الأسعار')

@section('content')
<div class="card">
    <div class="card-head">
        <div>
            <h2>عروض الأسعار</h2>
            <p class="sub">العروض المرسلة للعملاء وحالاتها.</p>
        </div>
        <a href="{{ route('sales.quotations.create') }}" class="btn btn-primary">+ عرض سعر جديد</a>
    </div>

    @if($quotations->isEmpty())
        <p class="empty">لا توجد عروض أسعار بعد.</p>
    @else
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>الرقم</th>
                        <th>العميل</th>
                        <th>التاريخ</th>
                        <th>سارٍ حتى</th>
                        <th>الصافي</th>
                        <th>الضريبة</th>
                        <th>الإجمالي</th>
                        <th>الحالة</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($quotations as $quotation)
                        <tr>
                            <td class="num strong">{{ $quotation->number }}</td>
                            <td>{{ $quotation->customer->name ?? '—' }}</td>
                            <td class="num">{{ $quotation->date->format('Y-m-d') }}</td>
                            <td class="num">{{ $quotation->valid_until?->format('Y-m-d') ?? '—' }}</td>
                            <td class="num">{{ number_format($quotation->subtotal, 2) }}</td>
                            <td class="num">{{ number_format($quotation->vat_amount, 2) }}</td>
                            <td class="num strong">{{ number_format($quotation->total, 2) }} ر.س</td>
                            <td><span class="badge {{ \App\Http\Controllers\SalesController::quotationStatusBadge($quotation->status) }}">{{ \App\Http\Controllers\SalesController::quotationStatusLabel($quotation->status) }}</span></td>
                            <td><a href="{{ route('sales.quotations.show', $quotation) }}" class="btn btn-sm btn-outline">عرض</a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
@endsection
