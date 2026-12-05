@extends('layouts.app')

@section('title', 'إضافة خصم من راتب')

@section('content')
<div class="card">
    <h2>إضافة خصم من راتب</h2>
    <p class="sub">الخصم لمرة واحدة يُخصم كاملاً في أول مسيرة تالية (أو ما أمكن منه إن ضاق الصافي، ويُستكمل في الشهر التالي). الخصم المتكرر يُخصم شهرياً حتى بلوغ إجماليه أو تاريخ نهايته أو إلغائه.</p>

    @if($errors->any())
        <div class="alert alert-error">{{ $errors->first() }}</div>
    @endif

    <form method="POST" action="{{ route('hr.deductions.store') }}">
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
                <label for="type">نوع الخصم *</label>
                <select id="type" name="type" class="form-control" required>
                    <option value="one_off" {{ old('type') === 'one_off' ? 'selected' : '' }}>لمرة واحدة (مثال: تلفيات)</option>
                    <option value="recurring" {{ old('type') === 'recurring' ? 'selected' : '' }}>متكرر شهرياً (مثال: قرض/غياب)</option>
                </select>
            </div>
        </div>
        <div class="form-row">
            <div class="form-group">
                <label for="reason">سبب الخصم *</label>
                <input type="text" id="reason" name="reason" class="form-control" value="{{ old('reason') }}" placeholder="مثال: تلفيات معدات — غياب بدون إذن" required>
            </div>
        </div>
        <div class="form-row">
            <div class="form-group">
                <label for="monthly_amount">المبلغ الشهري (ر.س) *</label>
                <input type="number" step="0.01" min="0.01" id="monthly_amount" name="monthly_amount" class="form-control" value="{{ old('monthly_amount') }}" required>
                <div class="hint">للخصم لمرة واحدة: هذا هو كامل المبلغ المخصوم.</div>
            </div>
            <div class="form-group">
                <label for="total_amount">إجمالي الاسترداد (ر.س)</label>
                <input type="number" step="0.01" min="0.01" id="total_amount" name="total_amount" class="form-control" value="{{ old('total_amount') }}">
                <div class="hint">للمتكرر فقط: اتركه فارغاً ليستمر الخصم حتى الإلغاء. للخصم لمرة واحدة يُساوى المبلغ الشهري تلقائياً.</div>
            </div>
        </div>
        <div class="form-row">
            <div class="form-group">
                <label for="start_date">يبدأ من *</label>
                <input type="date" id="start_date" name="start_date" class="form-control" value="{{ old('start_date', now()->format('Y-m-d')) }}" required>
            </div>
            <div class="form-group">
                <label for="end_date">ينتهي في (اختياري)</label>
                <input type="date" id="end_date" name="end_date" class="form-control" value="{{ old('end_date') }}">
            </div>
        </div>
        <button type="submit" class="btn btn-primary">تسجيل الخصم</button>
        <a href="{{ route('hr.deductions') }}" class="btn">إلغاء</a>
    </form>
</div>
@endsection
