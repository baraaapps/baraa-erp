@extends('layouts.app')

@section('title', 'الموظفون')

@section('content')
<div class="card">
    <div class="card-head">
        <div>
            <h2>الموظفون</h2>
            <p class="sub">جميع موظفي الشركة — {{ $employees->count() }} موظف</p>
        </div>
        <a href="{{ route('hr.employees.create') }}" class="btn btn-primary">+ إضافة موظف</a>
    </div>

    @if($employees->isEmpty())
        <p class="empty">لا يوجد موظفون بعد — أضف أول موظف من الزر أعلاه.</p>
    @else
    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>الرقم</th>
                    <th>الاسم</th>
                    <th>الجنسية</th>
                    <th>القسم</th>
                    <th>المسمى الوظيفي</th>
                    <th>الراتب الأساسي</th>
                    <th>البدلات</th>
                    <th>الإجمالي</th>
                    <th>الحالة</th>
                </tr>
            </thead>
            <tbody>
                @foreach($employees as $employee)
                <tr>
                    <td class="num">{{ $employee->employee_no }}</td>
                    <td><a href="{{ route('hr.employees.show', $employee) }}">{{ $employee->name }}</a></td>
                    <td>{{ $employee->nationality === 'saudi' ? 'سعودي' : 'غير سعودي' }}</td>
                    <td>{{ $employee->department->name ?? '—' }}</td>
                    <td>{{ $employee->job_title ?? '—' }}</td>
                    <td class="num">{{ number_format($employee->basic_salary, 2) }} ر.س</td>
                    <td class="num">{{ number_format($employee->allowances, 2) }} ر.س</td>
                    <td class="num strong">{{ number_format($employee->grossSalary(), 2) }} ر.س</td>
                    <td>
                        @if($employee->is_active)
                            <span class="badge badge-green">نشط</span>
                        @else
                            <span class="badge badge-gray">غير نشط</span>
                        @endif
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    @endif
</div>
@endsection
