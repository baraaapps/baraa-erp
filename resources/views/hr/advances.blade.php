@extends('layouts.app')

@section('title', 'سلف الرواتب')

@section('content')
<div class="card">
    <div class="card-head">
        <div>
            <h2>سلف الرواتب</h2>
            <p class="sub">سلف تُصرف للموظفين وتُسترد بأقساط شهرية من مسيرات الرواتب تلقائياً</p>
        </div>
        @if(auth()->user()?->hasPermission('hr.manage'))
            <a href="{{ route('hr.advances.create') }}" class="btn btn-primary">+ صرف سلفة جديدة</a>
        @endif
    </div>

    <div class="grid-kpi">
        <div class="kpi turq">
            <div class="kpi-label">إجمالي السلف المصروفة</div>
            <div class="kpi-value num">{{ number_format($totals['total'], 2) }} <small>ر.س</small></div>
        </div>
        <div class="kpi">
            <div class="kpi-label">الرصيد المستحق على الموظفين</div>
            <div class="kpi-value num">{{ number_format($totals['outstanding'], 2) }} <small>ر.س</small></div>
        </div>
        <div class="kpi green">
            <div class="kpi-label">سلف نشطة</div>
            <div class="kpi-value num">{{ $totals['active'] }}</div>
        </div>
    </div>

    @if($advances->isEmpty())
        <p class="empty">لا توجد سلف مسجلة بعد.</p>
    @else
    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>الموظف</th>
                    <th>التاريخ</th>
                    <th>المبلغ</th>
                    <th>القسط الشهري</th>
                    <th>المسدد</th>
                    <th>المتبقي</th>
                    <th>طريقة الصرف</th>
                    <th>الحالة</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @foreach($advances as $advance)
                <tr>
                    <td><a href="{{ route('hr.employees.show', $advance->employee) }}">{{ $advance->employee->name }}</a></td>
                    <td class="num">{{ $advance->date->format('Y-m-d') }}</td>
                    <td class="num">{{ number_format($advance->amount, 2) }}</td>
                    <td class="num">{{ number_format($advance->monthly_repayment, 2) }}</td>
                    <td class="num">{{ number_format($advance->repaidAmount(), 2) }}</td>
                    <td class="num strong">{{ number_format($advance->outstandingBalance(), 2) }}</td>
                    <td>{{ $advance->payment_method === 'bank' ? 'بنك' : 'نقداً' }}</td>
                    <td>
                        @if($advance->status === 'active')<span class="badge badge-amber">نشطة</span>
                        @elseif($advance->status === 'repaid')<span class="badge badge-green">مسددة</span>
                        @else<span class="badge badge-red">ملغاة</span>@endif
                    </td>
                    <td><a href="{{ route('hr.advances.show', $advance) }}">عرض</a></td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    @endif
</div>
@endsection
