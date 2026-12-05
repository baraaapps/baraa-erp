@extends('layouts.app')

@section('title', 'فاتورة جديدة')

@section('content')
@php
    $prefillLines = null;
    if ($prefill) {
        $prefillLines = $prefill->lines->map(fn ($l) => [
            'description' => $l->description,
            'product_id' => $l->product_id,
            'quantity' => $l->quantity,
            'unit_price' => $l->unit_price,
            'vat_rate' => $l->vat_rate,
        ])->all();
    }
@endphp
@if($promotions->isNotEmpty())
    <div class="alert alert-info promo-banner">
        🎉 <strong>عروض ترويجية سارية الآن:</strong>
        @foreach($promotions as $promo)
            <span class="badge badge-turq">{{ $promo->name }} — خصم {{ number_format($promo->percent, 2) }}% {{ $promo->product ? 'على '.$promo->product->name : 'على كل المنتجات' }}</span>
        @endforeach
        <span class="muted">تُطبَّق تلقائيًا على سطور الفاتورة (الأعلى نسبةً فقط، بلا تجميع).</span>
    </div>
@endif
<form method="POST" action="{{ route('sales.invoices.store') }}">
    @csrf
    <div class="card">
        <h2>فاتورة جديدة</h2>
        <p class="sub">تُنشأ الفاتورة كمسودة، ثم تُصدر من صفحة عرضها — عند الإصدار تُرحَّل القيود ويُخصم المخزون ويُولَّد رمز ZATCA.</p>

        <div class="form-row">
            <div class="form-group">
                <label for="customer_id">العميل *</label>
                <select id="customer_id" name="customer_id" class="form-control" required>
                    <option value="">— اختر العميل —</option>
                    @foreach($customers as $customer)
                        <option value="{{ $customer->id }}" {{ (int) old('customer_id', $prefill?->customer_id) === (int) $customer->id ? 'selected' : '' }}>{{ $customer->name }} — {{ $customer->city ?? '' }}</option>
                    @endforeach
                </select>
            </div>
            <div class="form-group">
                <label for="quotation_id">عرض سعر مقبول (اختياري)</label>
                <select id="quotation_id" name="quotation_id" class="form-control">
                    <option value="">— بدون عرض سعر —</option>
                    @foreach($quotations as $quotation)
                        <option value="{{ $quotation->id }}" {{ (int) old('quotation_id', $prefill?->id) === (int) $quotation->id ? 'selected' : '' }}>{{ $quotation->number }} — {{ $quotation->customer->name ?? '' }} — {{ number_format($quotation->total, 2) }} ر.س</option>
                    @endforeach
                </select>
            </div>
        </div>
        <div class="form-row">
            <div class="form-group">
                <label for="date">التاريخ *</label>
                <input type="date" id="date" name="date" class="form-control" value="{{ old('date', now()->format('Y-m-d')) }}" required>
            </div>
            <div class="form-group">
                <label for="due_date">تاريخ الاستحقاق</label>
                <input type="date" id="due_date" name="due_date" class="form-control" value="{{ old('due_date', now()->addDays(30)->format('Y-m-d')) }}">
            </div>
        </div>
        <div class="form-group">
            <label for="notes">ملاحظات</label>
            <input type="text" id="notes" name="notes" class="form-control" value="{{ old('notes') }}" placeholder="ملاحظات اختيارية">
        </div>
    </div>

    @include('sales._lines', ['products' => $products, 'prefillLines' => $prefillLines, 'showDiscount' => true])

    <button type="submit" class="btn btn-primary">حفظ الفاتورة كمسودة</button>
    <a href="{{ route('sales.invoices') }}" class="btn">إلغاء</a>
</form>
@endsection
