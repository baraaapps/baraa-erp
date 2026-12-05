@extends('layouts.app')

@section('title', 'الفواتير')

@section('content')
<div class="card">
    <div class="card-head">
        <div>
            <h2>الفواتير</h2>
            <p class="sub">فواتير المبيعات وحالات السداد.</p>
        </div>
        <a href="{{ route('sales.invoices.create') }}" class="btn btn-primary">+ فاتورة جديدة</a>
    </div>

    <div class="report-actions no-print" style="margin-bottom:14px">
        <a href="{{ route('sales.invoices') }}" class="btn btn-sm {{ $source === null ? 'btn-primary' : 'btn-outline' }}">كل الفواتير</a>
        <a href="{{ route('sales.invoices', ['source' => 'pos']) }}" class="btn btn-sm {{ $source === 'pos' ? 'btn-primary' : 'btn-outline' }}">🛒 نقاط البيع فقط</a>
        <a href="{{ route('sales.invoices', ['source' => 'regular']) }}" class="btn btn-sm {{ $source === 'regular' ? 'btn-primary' : 'btn-outline' }}">فواتير عادية فقط</a>
    </div>

    @if($invoices->isEmpty())
        <p class="empty">لا توجد فواتير بعد.</p>
    @else
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>الرقم</th>
                        <th>العميل</th>
                        <th>التاريخ</th>
                        <th>الاستحقاق</th>
                        <th>الإجمالي</th>
                        <th>المدفوع</th>
                        <th>المتبقي</th>
                        <th>الحالة</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($invoices as $invoice)
                        <tr>
                            <td class="num strong">{{ $invoice->number }}
                                @if($invoice->isPos())<span class="badge badge-turq">نقاط بيع</span>@endif
                            </td>
                            <td>{{ $invoice->customer->name ?? '—' }}</td>
                            <td class="num">{{ $invoice->date->format('Y-m-d') }}</td>
                            <td class="num">{{ $invoice->due_date?->format('Y-m-d') ?? '—' }}</td>
                            <td class="num">{{ number_format($invoice->total, 2) }} ر.س</td>
                            <td class="num">{{ number_format($invoice->paid_amount, 2) }} ر.س</td>
                            <td class="num">{{ number_format($invoice->remaining(), 2) }} ر.س</td>
                            <td><span class="badge {{ \App\Http\Controllers\SalesController::invoiceStatusBadge($invoice->status) }}">{{ \App\Http\Controllers\SalesController::invoiceStatusLabel($invoice->status) }}</span></td>
                            <td><a href="{{ route('sales.invoices.show', $invoice) }}" class="btn btn-sm btn-outline">عرض</a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
@endsection
