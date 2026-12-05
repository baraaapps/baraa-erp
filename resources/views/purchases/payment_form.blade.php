@extends('layouts.app')

@section('title', 'تسجيل سداد — ' . $bill->number)

@section('content')
<div class="card">
    <div class="card-head">
        <h2>تسجيل سداد لفاتورة {{ $bill->number }}</h2>
        <a href="{{ route('purchases.bills.show', $bill->id) }}" class="btn btn-outline">رجوع للفاتورة</a>
    </div>

    <p><strong>المورد:</strong> {{ $bill->supplier->name ?? '—' }}</p>
    <p><strong>إجمالي الفاتورة:</strong> <span class="num">{{ number_format($bill->total, 2) }} ر.س</span>
       &nbsp;|&nbsp; <strong>المدفوع:</strong> <span class="num">{{ number_format($bill->paid_amount, 2) }} ر.س</span>
       &nbsp;|&nbsp; <strong>المتبقي:</strong> <span class="num">{{ number_format($bill->remaining(), 2) }} ر.س</span></p>

    @if($errors->any())
        <div class="alert alert-danger">
            <ul>
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="POST" action="{{ route('purchases.bills.payments.store', $bill->id) }}">
        @csrf
        <div class="form-row">
            <div class="form-group">
                <label for="amount">المبلغ (ر.س) *</label>
                <input type="number" id="amount" name="amount" class="form-control" min="0.01" step="0.01" max="{{ $bill->remaining() }}" value="{{ old('amount', $bill->remaining()) }}" required>
            </div>
            <div class="form-group">
                <label for="method">طريقة السداد *</label>
                <select id="method" name="method" class="form-control" required>
                    <option value="bank" {{ old('method', 'bank') === 'bank' ? 'selected' : '' }}>بنك</option>
                    <option value="cash" {{ old('method') === 'cash' ? 'selected' : '' }}>نقداً</option>
                    <option value="transfer" {{ old('method') === 'transfer' ? 'selected' : '' }}>تحويل</option>
                </select>
            </div>
        </div>
        <div class="form-group">
            <label for="reference">المرجع</label>
            <input type="text" id="reference" name="reference" class="form-control" value="{{ old('reference') }}">
        </div>
        <button type="submit" class="btn btn-primary">تسجيل السداد</button>
    </form>
</div>
@endsection
