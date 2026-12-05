@extends('layouts.app')

@section('title', 'عرض سعر جديد')

@section('content')
<form method="POST" action="{{ route('sales.quotations.store') }}">
    @csrf
    <div class="card">
        <h2>عرض سعر جديد</h2>
        <p class="sub">اختر العميل وأضف البنود — تُحسب الضريبة 15% تلقائياً.</p>

        <div class="form-row">
            <div class="form-group">
                <label for="customer_id">العميل *</label>
                <select id="customer_id" name="customer_id" class="form-control" required>
                    <option value="">— اختر العميل —</option>
                    @foreach($customers as $customer)
                        <option value="{{ $customer->id }}" {{ (int) old('customer_id') === (int) $customer->id ? 'selected' : '' }}>{{ $customer->name }} — {{ $customer->city ?? '' }}</option>
                    @endforeach
                </select>
            </div>
            <div class="form-group">
                <label for="date">التاريخ *</label>
                <input type="date" id="date" name="date" class="form-control" value="{{ old('date', now()->format('Y-m-d')) }}" required>
            </div>
            <div class="form-group">
                <label for="valid_until">سارٍ حتى</label>
                <input type="date" id="valid_until" name="valid_until" class="form-control" value="{{ old('valid_until', now()->addDays(30)->format('Y-m-d')) }}">
            </div>
        </div>
        <div class="form-group">
            <label for="notes">ملاحظات</label>
            <input type="text" id="notes" name="notes" class="form-control" value="{{ old('notes') }}" placeholder="ملاحظات اختيارية تظهر في العرض">
        </div>
    </div>

    @include('sales._lines', ['products' => $products])

    <button type="submit" class="btn btn-primary">حفظ عرض السعر</button>
    <a href="{{ route('sales.quotations') }}" class="btn">إلغاء</a>
</form>
@endsection
