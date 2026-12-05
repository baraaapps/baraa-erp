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
    <div class="card-head">
        <div>
            <h2>السلف والخصومات ونهاية الخدمة</h2>
            <p class="sub">رصيد السلف المستحق — الخصومات النشطة — مكافأة نهاية الخدمة المستحقة حتى اليوم</p>
        </div>
        <a href="{{ route('hr.eosb.show', $employee) }}" class="btn btn-primary">نهاية الخدمة</a>
    </div>
    <div class="grid-kpi">
        <div class="kpi turq">
            <div class="kpi-label">رصيد السلف المستحق</div>
            <div class="kpi-value num">{{ number_format($employee->outstandingAdvanceBalance(), 2) }} <small>ر.س</small></div>
            <div class="kpi-note"><a href="{{ route('hr.advances') }}">عرض السلف</a></div>
        </div>
        <div class="kpi">
            <div class="kpi-label">خصومات نشطة</div>
            <div class="kpi-value num">{{ $employee->deductions->where('status', 'active')->count() }}</div>
            <div class="kpi-note"><a href="{{ route('hr.deductions') }}">عرض الخصومات</a></div>
        </div>
        <div class="kpi green">
            <div class="kpi-label">مكافأة نهاية الخدمة (تقديرية)</div>
            <div class="kpi-value num">{{ $employee->eosbSettlement ? number_format($employee->eosbSettlement->amount, 2) : ($eosbPreview ? number_format($eosbPreview['amount'], 2) : '—') }} <small>ر.س</small></div>
            <div class="kpi-note">{{ $employee->eosbSettlement ? 'تمت التسوية بتاريخ ' . $employee->eosbSettlement->settlement_date->format('Y-m-d') : ($eosbPreview ? number_format($eosbPreview['service_years'], 2) . ' سنة خدمة' : 'تاريخ التعيين غير مسجل') }}</div>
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
