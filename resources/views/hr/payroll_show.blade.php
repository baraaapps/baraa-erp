@extends('layouts.app')

@section('title', 'راتب ' . $payroll->employee->name . ' — ' . $payroll->month)

@section('content')
<div class="card">
    <div class="card-head">
        <div>
            <h2>راتب {{ $payroll->employee->name }} — {{ $payroll->month }}</h2>
            <p class="sub">{{ $payroll->employee->job_title ?? '' }} — {{ $payroll->employee->department->name ?? '' }} — {{ $payroll->employee->nationality === 'saudi' ? 'سعودي' : 'غير سعودي' }}</p>
        </div>
        <div>
            @if($payroll->status === 'paid')
                <span class="badge badge-green">مدفوع</span>
            @else
                <span class="badge badge-amber">مسودة</span>
            @endif
        </div>
    </div>

    <div class="table-wrap">
        <table class="table">
            <tbody>
                <tr><td>الراتب الأساسي</td><td class="num">{{ number_format($payroll->basic_salary, 2) }} ر.س</td></tr>
                <tr><td>البدلات</td><td class="num">{{ number_format($payroll->allowances, 2) }} ر.س</td></tr>
                <tr><td class="strong">الراتب الإجمالي</td><td class="num strong">{{ number_format($payroll->gross, 2) }} ر.س</td></tr>
                <tr><td>التأمينات الاجتماعية — حصة الموظف ({{ $payroll->employee->nationality === 'saudi' ? '10%' : '0%' }})</td><td class="num">− {{ number_format($payroll->gosi_employee, 2) }} ر.س</td></tr>
                <tr><td>التأمينات الاجتماعية — حصة صاحب العمل ({{ $payroll->employee->nationality === 'saudi' ? '12%' : '2%' }})</td><td class="num">{{ number_format($payroll->gosi_employer, 2) }} ر.س</td></tr>
                @foreach($payroll->advanceRepayments as $row)
                    <tr><td>استرداد سلفة — {{ $row->advance->reason ?? 'سلفة راتب' }} ({{ $row->advance->date->format('Y-m-d') }})</td><td class="num">− {{ number_format($row->amount, 2) }} ر.س</td></tr>
                @endforeach
                @foreach($payroll->deductionItems as $row)
                    <tr><td>خصم — {{ $row->deduction->reason }} ({{ $row->deduction->typeLabel() }})</td><td class="num">− {{ number_format($row->amount, 2) }} ر.س</td></tr>
                @endforeach
                @if($payroll->eosb_amount > 0)
                    <tr><td>مكافأة نهاية الخدمة</td><td class="num">+ {{ number_format($payroll->eosb_amount, 2) }} ر.س</td></tr>
                @endif
                <tr><td class="strong">صافي الراتب المستحق</td><td class="num strong">{{ number_format($payroll->net, 2) }} ر.س</td></tr>
            </tbody>
        </table>
    </div>

    <p class="muted small mt">عند الصرف يُسجَّل القيد المحاسبي: مدين 5020 (الرواتب والأجور) بالإجمالي + حصة صاحب العمل من التأمينات / دائن 1010 (الصندوق) بالصافي / دائن 2030 (مستحقات الموظفين) بإجمالي التأمينات
        @if($payroll->advance_repayment > 0)
            / دائن 1070 (سلف الموظفين) باسترداد السلفة {{ number_format($payroll->advance_repayment, 2) }} ر.س
        @endif
        @if($payroll->deductions_total > 0)
            / دائن 4020 (إيرادات أخرى) بالخصومات المستردة {{ number_format($payroll->deductions_total, 2) }} ر.س
        @endif
        @if($payroll->eosb_amount > 0)
            / مدين 2040 (مستحقات نهاية الخدمة) بمكافأة نهاية الخدمة {{ number_format($payroll->eosb_amount, 2) }} ر.س
        @endif
        .</p>

    <div class="mt">
        @if($payroll->status === 'draft')
            <form method="POST" action="{{ route('hr.payrolls.pay', $payroll) }}" style="display:inline">
                @csrf
                <button type="submit" class="btn btn-primary">صرف الراتب وتسجيل القيد</button>
            </form>
        @endif
        <a href="{{ route('hr.payrolls', ['month' => $payroll->month]) }}" class="btn">← عودة للمسيرات</a>
    </div>
</div>
@endsection
