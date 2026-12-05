@extends('layouts.app')

@section('title', 'نهاية خدمة ' . $employee->name)

@section('content')
<div class="card">
    <div class="card-head">
        <div>
            <h2>مكافأة نهاية الخدمة — {{ $employee->name }}</h2>
            <p class="sub">{{ $employee->employee_no }} — {{ $employee->job_title ?? 'بدون مسمى' }} — تاريخ التعيين {{ $employee->hire_date ? $employee->hire_date->format('Y-m-d') : 'غير مسجل' }} — {{ $employee->is_active ? 'موظف نشط' : 'منتهية خدمته' }}</p>
        </div>
        <div>
            @if($settlement)<span class="badge badge-green">تمت التسوية</span>
            @elseif($employee->is_active)<span class="badge badge-amber">نشط — لم تُسوَّ بعد</span>
            @else<span class="badge badge-red">غير نشط</span>@endif
        </div>
    </div>

    @if($preview)
    <div class="grid-kpi">
        <div class="kpi turq">
            <div class="kpi-label">مدة الخدمة</div>
            <div class="kpi-value num">{{ number_format($preview['service_years'], 2) }} <small>سنة</small></div>
            <div class="kpi-note">{{ number_format($preview['service_days']) }} يوماً حتى {{ $asOf }}</div>
        </div>
        <div class="kpi">
            <div class="kpi-label">الأجر الأخير (شهري)</div>
            <div class="kpi-value num">{{ number_format($preview['last_wage'], 2) }} <small>ر.س</small></div>
            <div class="kpi-note">الأساسي {{ number_format($employee->basic_salary, 2) }} + البدلات {{ number_format($employee->allowances, 2) }}</div>
        </div>
        <div class="kpi green">
            <div class="kpi-label">مكافأة نهاية الخدمة</div>
            <div class="kpi-value num">{{ number_format($preview['amount'], 2) }} <small>ر.س</small></div>
        </div>
    </div>

    <h2>كيف حُسبت المكافأة؟</h2>
    <p class="sub">وفق المادة 84 من نظام العمل السعودي: نصف أجر شهر عن كل سنة من سنوات الخدمة الخمس الأولى، وأجر شهر كامل عن كل سنة بعد ذلك — على أساس الأجر الأخير، وتُحسب السنة الكسرية بنسبة أيامها (أيام الخدمة ÷ 365).</p>
    <div class="table-wrap">
        <table class="table">
            <tbody>
                <tr><td>عن السنوات الخمس الأولى (نصف شهر × {{ number_format(min($preview['service_years'], 5), 2) }} سنة)</td><td class="num">{{ number_format($preview['first_five_amount'], 2) }} ر.س</td></tr>
                <tr><td>عن السنوات بعد الخامسة (شهر كامل × {{ number_format(max($preview['service_years'] - 5, 0), 2) }} سنة)</td><td class="num">{{ number_format($preview['after_five_amount'], 2) }} ر.س</td></tr>
                <tr><td class="strong">إجمالي المكافأة</td><td class="num strong">{{ number_format($preview['amount'], 2) }} ر.س</td></tr>
            </tbody>
        </table>
    </div>
    <p class="muted small">افتراضات موثقة: تُصرف المكافأة كاملة وفق المادة 84 (تخفيضات الاستقالة في المادة 85 غير مطبَّقة في هذا الإصدار)، والإجازات بدون أجر لا تُنقص مدة الخدمة، والأجر هو الأساسي + البدلات الثابتة المسجلة للموظف.</p>
    @else
        <div class="alert alert-error">لا يمكن حساب مكافأة نهاية الخدمة: تاريخ تعيين الموظف غير مسجل.</div>
    @endif

    @if($settlement)
    <h2>تفاصيل التسوية</h2>
    <div class="table-wrap">
        <table class="table">
            <tbody>
                <tr><td>تاريخ التسوية</td><td class="num">{{ $settlement->settlement_date->format('Y-m-d') }}</td></tr>
                <tr><td>مدة الخدمة عند التسوية</td><td class="num">{{ number_format($settlement->service_years, 2) }} سنة ({{ number_format($settlement->service_days) }} يوماً)</td></tr>
                <tr><td>الأجر المعتمد</td><td class="num">{{ number_format($settlement->last_wage, 2) }} ر.س</td></tr>
                <tr><td class="strong">المبلغ المُسوَّى</td><td class="num strong">{{ number_format($settlement->amount, 2) }} ر.س</td></tr>
                @if($settlement->payroll)
                    <tr><td>مسيرة الصرف</td><td><a href="{{ route('hr.payrolls.show', $settlement->payroll) }}">{{ $settlement->payroll->month }}</a> — {{ $settlement->payroll->status === 'paid' ? 'مدفوعة' : 'مسودة' }}</td></tr>
                @else
                    <tr><td>مسيرة الصرف</td><td>مسيرة شهر التسوية مدفوعة أصلاً — المبلغ مستحق في حساب 2040 (مستحقات نهاية الخدمة)</td></tr>
                @endif
            </tbody>
        </table>
    </div>
    @if($settlement->journalEntry)
        <p class="muted small">قيد الاستحقاق: <a href="{{ route('accounting.journal.show', $settlement->journalEntry) }}">{{ $settlement->journalEntry->number }}</a> — مدين 5060 (مصروف مكافأة نهاية الخدمة) / دائن 2040 (مستحقات نهاية الخدمة).</p>
    @endif
    @elseif($preview && $employee->is_active && auth()->user()?->hasPermission('hr.manage'))
    <div class="card" style="box-shadow:none; border:1px solid var(--border)">
        <h2>تنفيذ التسوية</h2>
        <p class="sub">عند التنفيذ: يُرحَّل قيد الاستحقاق (مدين 5060 / دائن 2040)، وتُضمّ المكافأة لمسيرة شهر التسوية، وتُنهى خدمة الموظف (يصبح غير نشط). لا يمكن تسوية الموظف مرتين.</p>
        <form method="POST" action="{{ route('hr.eosb.settle', $employee) }}" onsubmit="return confirm('تأكيد تسوية نهاية خدمة {{ $employee->name }} بمبلغ {{ number_format($preview['amount'], 2) }} ر.س؟ لا يمكن التراجع عن التسوية.')">
            @csrf
            <div class="form-row">
                <div class="form-group">
                    <label for="settlement_date">تاريخ التسوية *</label>
                    <input type="date" id="settlement_date" name="settlement_date" class="form-control" value="{{ old('settlement_date', now()->format('Y-m-d')) }}" required>
                </div>
                <div class="form-group">
                    <label for="notes">ملاحظات</label>
                    <input type="text" id="notes" name="notes" class="form-control" value="{{ old('notes') }}" placeholder="مثال: انتهاء عقد — استقالة">
                </div>
            </div>
            <button type="submit" class="btn btn-primary">تنفيذ التسوية — {{ number_format($preview['amount'], 2) }} ر.س</button>
        </form>
    </div>
    @endif

    <div class="mt">
        <a href="{{ route('hr.employees.show', $employee) }}" class="btn">← عودة لملف الموظف</a>
    </div>
</div>
@endsection
