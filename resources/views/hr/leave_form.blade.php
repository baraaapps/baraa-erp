@extends('layouts.app')

@section('title', 'طلب إجازة')

@section('content')
<div class="card">
    <h2>طلب إجازة جديد</h2>
    <p class="sub">يُحسب عدد الأيام تلقائياً من تاريخ البداية إلى تاريخ النهاية.</p>

    <form method="POST" action="{{ route('hr.leaves.store') }}">
        @csrf
        <div class="form-row">
            <div class="form-group">
                <label for="employee_id">الموظف *</label>
                <select id="employee_id" name="employee_id" class="form-control" required>
                    <option value="">— اختر الموظف —</option>
                    @foreach($employees as $employee)
                        <option value="{{ $employee->id }}" {{ old('employee_id') == $employee->id ? 'selected' : '' }}>{{ $employee->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="form-group">
                <label for="type">نوع الإجازة *</label>
                <select id="type" name="type" class="form-control" required>
                    <option value="annual" {{ old('type') === 'annual' ? 'selected' : '' }}>سنوية</option>
                    <option value="sick" {{ old('type') === 'sick' ? 'selected' : '' }}>مرضية</option>
                    <option value="emergency" {{ old('type') === 'emergency' ? 'selected' : '' }}>طارئة</option>
                    <option value="unpaid" {{ old('type') === 'unpaid' ? 'selected' : '' }}>بدون أجر</option>
                </select>
            </div>
        </div>
        <div class="form-row">
            <div class="form-group">
                <label for="start_date">من تاريخ *</label>
                <input type="date" id="start_date" name="start_date" class="form-control" value="{{ old('start_date') }}" required>
            </div>
            <div class="form-group">
                <label for="end_date">إلى تاريخ *</label>
                <input type="date" id="end_date" name="end_date" class="form-control" value="{{ old('end_date') }}" required>
            </div>
        </div>
        <div class="form-row">
            <div class="form-group">
                <label for="reason">السبب</label>
                <input type="text" id="reason" name="reason" class="form-control" value="{{ old('reason') }}">
            </div>
        </div>
        <button type="submit" class="btn btn-primary">تقديم الطلب</button>
        <a href="{{ route('hr.leaves') }}" class="btn">إلغاء</a>
    </form>
</div>
@endsection
