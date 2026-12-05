@extends('layouts.app')

@section('title', 'صرف سلفة جديدة')

@section('content')
<div class="card">
    <h2>صرف سلفة جديدة</h2>
    <p class="sub">تُرحَّل السلفة فوراً للقيد المحاسبي: مدين 1070 (سلف الموظفين) / دائن 1010 (الصندوق) أو 1020 (البنك)، وتُسترد بأقساط شهرية من مسيرات الرواتب.</p>

    @if($errors->any())
        <div class="alert alert-error">{{ $errors->first() }}</div>
    @endif

    <form method="POST" action="{{ route('hr.advances.store') }}">
        @csrf
        <div class="form-row">
            <div class="form-group">
                <label for="employee_id">الموظف *</label>
                <select id="employee_id" name="employee_id" class="form-control" required>
                    <option value="">— اختر الموظف —</option>
                    @foreach($employees as $employee)
                        <option value="{{ $employee->id }}" {{ old('employee_id') == $employee->id ? 'selected' : '' }}>{{ $employee->name }} — {{ number_format($employee->grossSalary(), 2) }} ر.س</option>
                    @endforeach
                </select>
            </div>
            <div class="form-group">
                <label for="date">التاريخ *</label>
                <input type="date" id="date" name="date" class="form-control" value="{{ old('date', now()->format('Y-m-d')) }}" required>
            </div>
        </div>
        <div class="form-row">
            <div class="form-group">
                <label for="amount">مبلغ السلفة (ر.س) *</label>
                <input type="number" step="0.01" min="0.01" id="amount" name="amount" class="form-control" value="{{ old('amount') }}" required>
            </div>
            <div class="form-group">
                <label for="monthly_repayment">القسط الشهري (ر.س) *</label>
                <input type="number" step="0.01" min="0.01" id="monthly_repayment" name="monthly_repayment" class="form-control" value="{{ old('monthly_repayment') }}" required>
                <div class="hint">يُخصم من راتب الموظف كل شهر حتى اكتمال السداد.</div>
            </div>
            <div class="form-group">
                <label for="payment_method">طريقة الصرف *</label>
                <select id="payment_method" name="payment_method" class="form-control" required>
                    <option value="cash" {{ old('payment_method') === 'cash' ? 'selected' : '' }}>نقداً (الصندوق 1010)</option>
                    <option value="bank" {{ old('payment_method') === 'bank' ? 'selected' : '' }}>بنك (الراجحي 1020)</option>
                </select>
            </div>
        </div>
        <div class="form-row">
            <div class="form-group">
                <label for="reason">السبب</label>
                <input type="text" id="reason" name="reason" class="form-control" value="{{ old('reason') }}" placeholder="مثال: سلفة شخصية">
            </div>
        </div>
        <button type="submit" class="btn btn-primary">صرف السلفة وتسجيل القيد</button>
        <a href="{{ route('hr.advances') }}" class="btn">إلغاء</a>
    </form>
</div>
@endsection
