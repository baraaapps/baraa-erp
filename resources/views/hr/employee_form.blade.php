@extends('layouts.app')

@section('title', 'إضافة موظف')

@section('content')
<div class="card">
    <h2>إضافة موظف جديد</h2>
    <p class="sub">سيتم توليد رقم الموظف تلقائياً (EMP-XXX).</p>

    <form method="POST" action="{{ route('hr.employees.store') }}">
        @csrf
        <div class="form-row">
            <div class="form-group">
                <label for="name">الاسم *</label>
                <input type="text" id="name" name="name" class="form-control" value="{{ old('name') }}" required>
            </div>
            <div class="form-group">
                <label for="nationality">الجنسية *</label>
                <select id="nationality" name="nationality" class="form-control" required>
                    <option value="saudi" {{ old('nationality', 'saudi') === 'saudi' ? 'selected' : '' }}>سعودي</option>
                    <option value="non_saudi" {{ old('nationality') === 'non_saudi' ? 'selected' : '' }}>غير سعودي</option>
                </select>
            </div>
        </div>
        <div class="form-row">
            <div class="form-group">
                <label for="department_id">القسم *</label>
                <select id="department_id" name="department_id" class="form-control" required>
                    <option value="">— اختر القسم —</option>
                    @foreach($departments as $department)
                        <option value="{{ $department->id }}" {{ old('department_id') == $department->id ? 'selected' : '' }}>{{ $department->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="form-group">
                <label for="job_title">المسمى الوظيفي</label>
                <input type="text" id="job_title" name="job_title" class="form-control" value="{{ old('job_title') }}">
            </div>
        </div>
        <div class="form-row">
            <div class="form-group">
                <label for="basic_salary">الراتب الأساسي (ر.س) *</label>
                <input type="number" step="0.01" min="0" id="basic_salary" name="basic_salary" class="form-control" value="{{ old('basic_salary') }}" required>
            </div>
            <div class="form-group">
                <label for="allowances">البدلات (ر.س)</label>
                <input type="number" step="0.01" min="0" id="allowances" name="allowances" class="form-control" value="{{ old('allowances', 0) }}">
            </div>
            <div class="form-group">
                <label for="hire_date">تاريخ التعيين</label>
                <input type="date" id="hire_date" name="hire_date" class="form-control" value="{{ old('hire_date') }}">
            </div>
        </div>
        <button type="submit" class="btn btn-primary">حفظ الموظف</button>
        <a href="{{ route('hr.employees') }}" class="btn">إلغاء</a>
    </form>
</div>
@endsection
