@extends('layouts.app')

@section('title', $employee->name)

@section('content')
<div class="card">
    <div class="card-head">
        <div>
            <h2>{{ $employee->name }}</h2>
            <p class="sub">{{ $employee->employee_no }} — {{ $employee->job_title ?? 'بدون مسمى' }} — {{ $employee->department->name ?? '—' }}</p>
        </div>
        <a href="{{ route('hr.employees') }}" class="btn">← عودة للموظفين</a>
    </div>

    <div class="grid-kpi">
        <div class="kpi turq">
            <div class="kpi-label">الراتب الأساسي</div>
            <div class="kpi-value num">{{ number_format($employee->basic_salary, 2) }} <small>ر.س</small></div>
        </div>
        <div class="kpi">
            <div class="kpi-label">البدلات</div>
            <div class="kpi-value num">{{ number_format($employee->allowances, 2) }} <small>ر.س</small></div>
        </div>
        <div class="kpi green">
            <div class="kpi-label">الإجمالي الشهري</div>
            <div class="kpi-value num">{{ number_format($employee->grossSalary(), 2) }} <small>ر.س</small></div>
        </div>
        <div class="kpi">
            <div class="kpi-label">الجنسية / التعيين</div>
            <div class="kpi-value" style="font-size:20px">{{ $employee->nationality === 'saudi' ? 'سعودي' : 'غير سعودي' }}</div>
            <div class="kpi-note">{{ $employee->hire_date ? $employee->hire_date->format('Y-m-d') : '—' }}</div>
        </div>
    </div>
</div>

<div class="card">
    <h2>ملخص الحضور</h2>
    <p class="sub">حاضر {{ $attendanceSummary['present'] }} — متأخر {{ $attendanceSummary['late'] }} — غائب {{ $attendanceSummary['absent'] }} — إجازة {{ $attendanceSummary['leave'] }}</p>
</div>

<div class="grid-2">
    <div class="card">
        <h2>الإجازات</h2>
        @if($employee->leaves->isEmpty())
            <p class="empty">لا توجد إجازات مسجلة.</p>
        @else
        <table class="table">
            <thead><tr><th>النوع</th><th>من</th><th>إلى</th><th>الأيام</th><th>الحالة</th></tr></thead>
            <tbody>
                @foreach($employee->leaves as $leave)
                <tr>
                    <td>{{ ['annual' => 'سنوية', 'sick' => 'مرضية', 'emergency' => 'طارئة', 'unpaid' => 'بدون أجر'][$leave->type] ?? $leave->type }}</td>
                    <td class="num">{{ $leave->start_date->format('Y-m-d') }}</td>
                    <td class="num">{{ $leave->end_date->format('Y-m-d') }}</td>
                    <td class="num">{{ $leave->days }}</td>
                    <td>
                        @if($leave->status === 'approved')<span class="badge badge-green">معتمدة</span>
                        @elseif($leave->status === 'rejected')<span class="badge badge-red">مرفوضة</span>
                        @else<span class="badge badge-amber">قيد الانتظار</span>@endif
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>
        @endif
    </div>

    <div class="card">
        <h2>الرواتب</h2>
        @if($employee->payrolls->isEmpty())
            <p class="empty">لا توجد مسيرات رواتب بعد.</p>
        @else
        <table class="table">
            <thead><tr><th>الشهر</th><th>الإجمالي</th><th>الصافي</th><th>الحالة</th><th></th></tr></thead>
            <tbody>
                @foreach($employee->payrolls as $payroll)
                <tr>
                    <td class="num">{{ $payroll->month }}</td>
                    <td class="num">{{ number_format($payroll->gross, 2) }}</td>
                    <td class="num">{{ number_format($payroll->net, 2) }}</td>
                    <td>
                        @if($payroll->status === 'paid')<span class="badge badge-green">مدفوع</span>
                        @else<span class="badge badge-amber">مسودة</span>@endif
                    </td>
                    <td><a href="{{ route('hr.payrolls.show', $payroll) }}">عرض</a></td>
                </tr>
                @endforeach
            </tbody>
        </table>
        @endif
    </div>
</div>
@endsection
