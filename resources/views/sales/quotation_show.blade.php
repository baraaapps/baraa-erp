@extends('layouts.app')

@section('title', 'عرض السعر '.$quotation->number)

@section('content')
<div class="card">
    <div class="card-head">
        <div>
            <h2>عرض سعر {{ $quotation->number }}</h2>
            <p class="sub">{{ $quotation->customer->name ?? '—' }} — {{ $quotation->date->format('Y-m-d') }} — سارٍ حتى {{ $quotation->valid_until?->format('Y-m-d') ?? '—' }}</p>
        </div>
        <span class="badge {{ \App\Http\Controllers\SalesController::quotationStatusBadge($quotation->status) }}">{{ \App\Http\Controllers\SalesController::quotationStatusLabel($quotation->status) }}</span>
    </div>

    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>البيان</th>
                    <th>المنتج</th>
                    <th>الكمية</th>
                    <th>سعر الوحدة</th>
                    <th>صافي البند</th>
                </tr>
            </thead>
            <tbody>
                @foreach($quotation->lines as $line)
                    <tr>
                        <td>{{ $line->description }}</td>
                        <td>{{ $line->product->name ?? '—' }}</td>
                        <td class="num">{{ $line->quantity }}</td>
                        <td class="num">{{ number_format($line->unit_price, 2) }} ر.س</td>
                        <td class="num">{{ number_format($line->quantity * $line->unit_price, 2) }} ر.س</td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot>
                <tr><td colspan="4">الصافي</td><td class="num">{{ number_format($quotation->subtotal, 2) }} ر.س</td></tr>
                <tr><td colspan="4">ضريبة القيمة المضافة (15%)</td><td class="num">{{ number_format($quotation->vat_amount, 2) }} ر.س</td></tr>
                <tr><td colspan="4">الإجمالي</td><td class="num">{{ number_format($quotation->total, 2) }} ر.س</td></tr>
            </tfoot>
        </table>
    </div>

    @if($quotation->notes)
        <p class="mt"><span class="muted">ملاحظات:</span> {{ $quotation->notes }}</p>
    @endif

    <div class="mt">
        @if(in_array($quotation->status, ['draft', 'sent'], true))
            <form method="POST" action="{{ route('sales.quotations.accept', $quotation) }}" style="display:inline">
                @csrf
                <button type="submit" class="btn btn-primary">قبول العرض</button>
            </form>
        @endif
        @if($quotation->status === 'accepted')
            <a href="{{ route('sales.invoices.create', ['quotation_id' => $quotation->id]) }}" class="btn btn-navy">تحويل إلى فاتورة</a>
        @endif
        <a href="{{ route('sales.quotations') }}" class="btn">عودة للعروض</a>
    </div>
</div>
@endsection
