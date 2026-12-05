@extends('layouts.app')

@section('title', 'الخصومات من الرواتب')

@section('content')
<div class="card">
    <div class="card-head">
        <div>
            <h2>الخصومات من الرواتب</h2>
            <p class="sub">خصومات لمرة واحدة أو متكررة تُخصم تلقائياً في مسيرات الرواتب التالية حتى اكتمال استردادها</p>
        </div>
        @if(auth()->user()?->hasPermission('hr.manage'))
            <a href="{{ route('hr.deductions.create') }}" class="btn btn-primary">+ إضافة خصم</a>
        @endif
    </div>

    <div class="grid-kpi">
        <div class="kpi turq">
            <div class="kpi-label">خصومات نشطة</div>
            <div class="kpi-value num">{{ $totals['active'] }}</div>
        </div>
        <div class="kpi green">
            <div class="kpi-label">المسترد عبر الرواتب</div>
            <div class="kpi-value num">{{ number_format($totals['recovered'], 2) }} <small>ر.س</small></div>
        </div>
        <div class="kpi">
            <div class="kpi-label">المتبقي استرداده (نشط)</div>
            <div class="kpi-value num">{{ number_format($totals['remaining'], 2) }} <small>ر.س</small></div>
        </div>
    </div>

    @if($deductions->isEmpty())
        <p class="empty">لا توجد خصومات مسجلة بعد.</p>
    @else
    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>الموظف</th>
                    <th>النوع</th>
                    <th>السبب</th>
                    <th>المبلغ الشهري</th>
                    <th>الإجمالي</th>
                    <th>المسترد</th>
                    <th>المتبقي</th>
                    <th>من تاريخ</th>
                    <th>الحالة</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @foreach($deductions as $deduction)
                <tr>
                    <td><a href="{{ route('hr.employees.show', $deduction->employee) }}">{{ $deduction->employee->name }}</a></td>
                    <td>{{ $deduction->typeLabel() }}</td>
                    <td>{{ $deduction->reason }}</td>
                    <td class="num">{{ number_format($deduction->monthly_amount, 2) }}</td>
                    <td class="num">{{ $deduction->total_amount ? number_format($deduction->total_amount, 2) : '—' }}</td>
                    <td class="num">{{ number_format($deduction->recoveredAmount(), 2) }}</td>
                    <td class="num strong">{{ $deduction->remainingToRecover() !== null ? number_format($deduction->remainingToRecover(), 2) : 'بلا سقف' }}</td>
                    <td class="num">{{ $deduction->start_date->format('Y-m-d') }}</td>
                    <td>
                        @if($deduction->status === 'active')<span class="badge badge-amber">نشط</span>
                        @elseif($deduction->status === 'completed')<span class="badge badge-green">مكتمل</span>
                        @else<span class="badge badge-red">ملغى</span>@endif
                    </td>
                    <td>
                        @if($deduction->status === 'active' && auth()->user()?->hasPermission('hr.manage'))
                            <form method="POST" action="{{ route('hr.deductions.cancel', $deduction) }}" style="display:inline" onsubmit="return confirm('إلغاء هذا الخصم؟')">
                                @csrf
                                <button type="submit" class="btn" style="padding:4px 10px">إلغاء</button>
                            </form>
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
