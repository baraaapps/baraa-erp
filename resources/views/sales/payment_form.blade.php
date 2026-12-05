@extends('layouts.app')

@section('title', 'تسجيل دفعة — '.$invoice->number)

@section('content')
<div class="card">
    <h2>تسجيل دفعة على الفاتورة {{ $invoice->number }}</h2>
    <p class="sub">
        العميل: {{ $invoice->customer->name ?? '—' }} —
        الإجمالي: {{ number_format($invoice->total, 2) }} ر.س —
        المدفوع: {{ number_format($invoice->paid_amount, 2) }} ر.س —
        المتبقي: <strong>{{ number_format($invoice->remaining(), 2) }} ر.س</strong>
    </p>

    <form method="POST" action="{{ route('sales.invoices.payments.store', $invoice) }}">
        @csrf
        <div class="form-row">
            <div class="form-group">
                <label for="amount">المبلغ (ر.س) *</label>
                <input type="number" step="0.01" min="0.01" max="{{ $invoice->remaining() }}" id="amount" name="amount" class="form-control num" value="{{ old('amount', $invoice->remaining()) }}" required>
                <p class="hint">الحد الأقصى هو المتبقي على الفاتورة.</p>
            </div>
            <div class="form-group">
                <label for="method">طريقة الدفع *</label>
                <select id="method" name="method" class="form-control" required>
                    <option value="cash" {{ old('method') === 'cash' ? 'selected' : '' }}>نقدي — الصندوق (1010)</option>
                    <option value="mada" {{ old('method') === 'mada' ? 'selected' : '' }}>مدى — الصندوق (1010)</option>
                    <option value="bank" {{ old('method') === 'bank' ? 'selected' : '' }}>بنكي — الراجحي (1020)</option>
                    <option value="transfer" {{ old('method') === 'transfer' ? 'selected' : '' }}>تحويل — البنك (1020)</option>
                </select>
            </div>
        </div>
        <div class="form-group">
            <label for="reference">المرجع (اختياري)</label>
            <input type="text" id="reference" name="reference" class="form-control" value="{{ old('reference') }}" placeholder="مثال: رقم الإيصال أو العملية">
        </div>
        <button type="submit" class="btn btn-primary">تسجيل الدفعة</button>
        <a href="{{ route('sales.invoices.show', $invoice) }}" class="btn">إلغاء</a>
    </form>
</div>
@endsection
