@extends('layouts.app')

@section('title', 'الرواتب')

@section('content')
<div class="card">
    <div class="card-head">
        <div>
            <h2>مسيرات الرواتب</h2>
            <p class="sub">حساب الرواتب والتأمينات الاجتماعية (GOSI) شهرياً</p>
        </div>
        <form method="POST" action="{{ route('hr.payrolls.generate') }}" style="display:flex; gap:8px; align-items:center">
            @csrf
            <input type="month" name="month" class="form-control" style="width:auto" value="{{ $month ?? now()->format('Y-m') }}" required>
            <button type="submit" class="btn btn-primary">توليد مسيرة الشهر</button>
        </form>
    </div>

    @if($months->isNotEmpty())
    <form method="GET" action="{{ route('hr.payrolls') }}" style="margin-bottom:14px; display:flex; gap:8px; align-items:center">
        <label class="muted small">عرض شهر:</label>
        <select name="month" class="form-control" style="width:auto" onchange="this.form.submit()">
            <option value="">كل الشهور</option>
            @foreach($months as $m)
                <option value="{{ $m }}" {{ $month === $m ? 'selected' : '' }}>{{ $m }}</option>
            @endforeach
        </select>
    </form>
    @endif

    <div class="grid-kpi">
        <div class="kpi turq">
            <div class="kpi-label">إجمالي الرواتب</div>
            <div class="kpi-value num">{{ number_format($totals['gross'], 2) }} <small>ر.س</small></div>
        </div>
        <div class="kpi">
            <div class="kpi-label">حصة الموظفين (GOSI)</div>
            <div class="kpi-value num">{{ number_format($totals['gosi_employee'], 2) }} <small>ر.س</small></div>
        </div>
        <div class="kpi">
            <div class="kpi-label">حصة صاحب العمل (GOSI)</div>
            <div class="kpi-value num">{{ number_format($totals['gosi_employer'], 2) }} <small>ر.س</small></div>
        </div>
        <div class="kpi green">
            <div class="kpi-label">صافي المستحق</div>
            <div class="kpi-value num">{{ number_format($totals['net'], 2) }} <small>ر.س</small></div>
        </div>
    </div>

    @if($payrolls->isEmpty())
        <p class="empty">لا توجد مسيرات رواتب بعد — ولّد مسيرة شهر من الأعلى.</p>
    @else
    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>الشهر</th>
                    <th>الموظف</th>
                    <th>الأساسي</th>
                    <th>البدلات</th>
                    <th>الإجمالي</th>
                    <th>حصة الموظف</th>
                    <th>حصة صاحب العمل</th>
                    <th>سلف</th>
                    <th>خصومات</th>
                    <th>نهاية خدمة</th>
                    <th>الصافي</th>
                    <th>الحالة</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @foreach($payrolls as $payroll)
                <tr>
                    <td class="num">{{ $payroll->month }}</td>
                    <td><a href="{{ route('hr.employees.show', $payroll->employee) }}">{{ $payroll->employee->name }}</a></td>
                    <td class="num">{{ number_format($payroll->basic_salary, 2) }}</td>
                    <td class="num">{{ number_format($payroll->allowances, 2) }}</td>
                    <td class="num">{{ number_format($payroll->gross, 2) }}</td>
                    <td class="num">{{ number_format($payroll->gosi_employee, 2) }}</td>
                    <td class="num">{{ number_format($payroll->gosi_employer, 2) }}</td>
                    <td class="num">{{ $payroll->advance_repayment > 0 ? '− ' . number_format($payroll->advance_repayment, 2) : '—' }}</td>
                    <td class="num">{{ $payroll->deductions_total > 0 ? '− ' . number_format($payroll->deductions_total, 2) : '—' }}</td>
                    <td class="num">{{ $payroll->eosb_amount > 0 ? '+ ' . number_format($payroll->eosb_amount, 2) : '—' }}</td>
                    <td class="num strong">{{ number_format($payroll->net, 2) }}</td>
                    <td>
                        @if($payroll->status === 'paid')<span class="badge badge-green">مدفوع</span>
                        @else<span class="badge badge-amber">مسودة</span>@endif
                    </td>
                    <td><a href="{{ route('hr.payrolls.show', $payroll) }}">عرض</a></td>
                </tr>
                @endforeach
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="4">الإجمالي</td>
                    <td class="num">{{ number_format($totals['gross'], 2) }}</td>
                    <td class="num">{{ number_format($totals['gosi_employee'], 2) }}</td>
                    <td class="num">{{ number_format($totals['gosi_employer'], 2) }}</td>
                    <td class="num">{{ number_format($totals['advance_repayment'], 2) }}</td>
                    <td class="num">{{ number_format($totals['deductions_total'], 2) }}</td>
                    <td class="num">{{ number_format($totals['eosb_amount'], 2) }}</td>
                    <td class="num">{{ number_format($totals['net'], 2) }}</td>
                    <td colspan="2"></td>
                </tr>
            </tfoot>
        </table>
    </div>
    @endif
</div>
@endsection
