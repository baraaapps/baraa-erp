@extends('layouts.app')

@section('title', 'خطة تقسيط جديدة')

@section('content')
<div class="card">
    <h2>خطة تقسيط جديدة</h2>
    <p class="sub">تُقسَّط الفاتورة المصدرة إلى أقساط شهرية متساوية — مجموع الأقساط يساوي المتبقي عليها بالضبط (فروقات التقريب على القسط الأخير). الدفعة الأولى اختيارية وتُسدَّد فورًا كدفعة فاتورة.</p>

    <form method="POST" action="{{ route('installments.store') }}">
        @csrf
        <div class="form-row">
            <div class="form-group">
                <label for="invoice_id">الفاتورة *</label>
                <select id="invoice_id" name="invoice_id" class="form-control" required>
                    <option value="">— اختر فاتورة مصدرة —</option>
                    @foreach($invoices as $inv)
                        <option value="{{ $inv->id }}" {{ (int) old('invoice_id', $selectedInvoice?->id) === $inv->id ? 'selected' : '' }}>
                            {{ $inv->number }} — {{ $inv->customer->name ?? '—' }} — المتبقي {{ number_format($inv->remaining(), 2) }} ر.س
                        </option>
                    @endforeach
                </select>
                <p class="hint">تظهر فقط الفواتير المصدرة التي لها مبلغ متبقٍّ وبلا خطة تقسيط نشطة.</p>
            </div>
            <div class="form-group">
                <label for="installments_count">عدد الأقساط الشهرية *</label>
                <input type="number" min="2" max="24" id="installments_count" name="installments_count" class="form-control num" value="{{ old('installments_count', 6) }}" required>
                <p class="hint">من 2 إلى 24 قسطًا شهريًا.</p>
            </div>
        </div>
        <div class="form-row">
            <div class="form-group">
                <label for="first_due_date">تاريخ استحقاق القسط الأول *</label>
                <input type="date" id="first_due_date" name="first_due_date" class="form-control" value="{{ old('first_due_date', now()->addMonth()->format('Y-m-d')) }}" required>
                <p class="hint">الأقساط التالية تستحق شهريًا في اليوم نفسه.</p>
            </div>
            <div class="form-group">
                <label for="down_payment">الدفعة الأولى (ر.س) — اختياري</label>
                <input type="number" step="0.01" min="0" id="down_payment" name="down_payment" class="form-control num" value="{{ old('down_payment', 0) }}">
                <p class="hint">تُسجَّل فورًا كدفعة على الفاتورة، وتُقسَّط الباقي فقط.</p>
            </div>
        </div>
        <div class="form-group">
            <label for="notes">ملاحظات (اختياري)</label>
            <input type="text" id="notes" name="notes" class="form-control" value="{{ old('notes') }}" placeholder="مثال: تقسيط حسب اتفاق العميل">
        </div>
        <button type="submit" class="btn btn-primary">إنشاء الخطة</button>
        <a href="{{ route('installments.index') }}" class="btn">إلغاء</a>
    </form>
</div>
@endsection
