@extends('layouts.app')

@section('title', 'سلفة ' . $advance->employee->name)

@section('content')
<div class="card">
    <div class="card-head">
        <div>
            <h2>سلفة {{ $advance->employee->name }}</h2>
            <p class="sub">{{ $advance->date->format('Y-m-d') }} — {{ $advance->reason ?? 'بدون سبب مسجل' }} — صرف {{ $advance->payment_method === 'bank' ? 'بنك' : 'نقداً' }}</p>
        </div>
        <div>
            @if($advance->status === 'active')<span class="badge badge-amber">نشطة</span>
            @elseif($advance->status === 'repaid')<span class="badge badge-green">مسددة</span>
            @else<span class="badge badge-red">ملغاة</span>@endif
        </div>
    </div>

    <div class="grid-kpi">
        <div class="kpi turq">
            <div class="kpi-label">مبلغ السلفة</div>
            <div class="kpi-value num">{{ number_format($advance->amount, 2) }} <small>ر.س</small></div>
        </div>
        <div class="kpi">
            <div class="kpi-label">القسط الشهري</div>
            <div class="kpi-value num">{{ number_format($advance->monthly_repayment, 2) }} <small>ر.س</small></div>
        </div>
        <div class="kpi green">
            <div class="kpi-label">المسدد عبر الرواتب</div>
            <div class="kpi-value num">{{ number_format($advance->repaidAmount(), 2) }} <small>ر.س</small></div>
        </div>
        <div class="kpi">
            <div class="kpi-label">المتبقي على الموظف</div>
            <div class="kpi-value num">{{ number_format($advance->outstandingBalance(), 2) }} <small>ر.س</small></div>
        </div>
    </div>

    @if($advance->journalEntry)
        <p class="muted small">قيد الصرف: <a href="{{ route('accounting.journal.show', $advance->journalEntry) }}">{{ $advance->journalEntry->number }}</a> — مدين 1070 (سلف الموظفين) / دائن {{ $advance->payment_method === 'bank' ? '1020 (البنك)' : '1010 (الصندوق)' }}.</p>
    @endif

    <h2>جدول السداد</h2>
    @if($advance->repayments->isEmpty())
        <p class="empty">لم يُخصم أي قسط بعد — سيظهر أول قسط في مسيرة الراتب التالية للموظف.</p>
    @else
    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr><th>شهر المسيرة</th><th>المبلغ المخصوم</th><th>حالة المسيرة</th><th></th></tr>
            </thead>
            <tbody>
                @foreach($advance->repayments as $row)
                <tr>
                    <td class="num">{{ $row->payroll->month }}</td>
                    <td class="num">{{ number_format($row->amount, 2) }} ر.س</td>
                    <td>
                        @if($row->payroll->status === 'paid')<span class="badge badge-green">مدفوعة</span>
                        @else<span class="badge badge-amber">مسودة</span>@endif
                    </td>
                    <td><a href="{{ route('hr.payrolls.show', $row->payroll) }}">عرض المسيرة</a></td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    @endif

    <div class="mt">
        @if($advance->status === 'active' && auth()->user()?->hasPermission('hr.manage'))
            <form method="POST" action="{{ route('hr.advances.cancel', $advance) }}" style="display:inline" onsubmit="return confirm('إلغاء هذه السلفة؟ لا يمكن إلغاؤها بعد سداد أي جزء منها.')">
                @csrf
                <button type="submit" class="btn">إلغاء السلفة</button>
            </form>
        @endif
        <a href="{{ route('hr.advances') }}" class="btn">← عودة للسلف</a>
    </div>
</div>
@endsection
