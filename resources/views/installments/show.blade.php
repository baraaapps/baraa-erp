@extends('layouts.app')

@section('title', 'خطة التقسيط '.$plan->number)

@section('content')
<div class="card">
    <div class="card-head">
        <div>
            <h2>خطة التقسيط {{ $plan->number }}</h2>
            <p class="sub">
                الفاتورة <a href="{{ route('sales.invoices.show', $plan->invoice) }}">{{ $plan->invoice->number ?? '—' }}</a>
                — {{ $plan->customer->name ?? '—' }}
                — أول استحقاق {{ $plan->first_due_date->format('Y-m-d') }}
                @if($plan->notes) — {{ $plan->notes }} @endif
            </p>
        </div>
        <span class="badge {{ $plan->displayStatus() === 'completed' ? 'badge-green' : ($plan->displayStatus() === 'overdue' ? 'badge-red' : 'badge-amber') }}">{{ $plan->displayStatusLabel() }}</span>
    </div>

    <div class="grid-kpi">
        <div class="kpi"><div class="kpi-label">المبلغ المموَّل</div><div class="kpi-value num">{{ number_format($plan->total_amount, 2) }} <small>ر.س</small></div></div>
        <div class="kpi"><div class="kpi-label">الدفعة الأولى</div><div class="kpi-value num">{{ number_format($plan->down_payment, 2) }} <small>ر.س</small></div></div>
        <div class="kpi green"><div class="kpi-label">المُحصَّل من الأقساط</div><div class="kpi-value num">{{ number_format($plan->collectedAmount(), 2) }} <small>ر.س</small></div></div>
        <div class="kpi amber"><div class="kpi-label">المتبقي من الأقساط</div><div class="kpi-value num">{{ number_format($plan->remainingAmount(), 2) }} <small>ر.س</small></div></div>
        @if($plan->overdueInstallments()->isNotEmpty())
            <div class="kpi red"><div class="kpi-label">أقساط متأخرة</div><div class="kpi-value num">{{ $plan->overdueInstallments()->count() }} <small>قسط</small></div><div class="kpi-sub num">{{ number_format($plan->overdueAmount(), 2) }} ر.س</div></div>
        @endif
        @if($plan->dueSoonInstallments()->isNotEmpty())
            <div class="kpi amber"><div class="kpi-label">مستحقة خلال 7 أيام</div><div class="kpi-value num">{{ $plan->dueSoonInstallments()->count() }} <small>قسط</small></div><div class="kpi-sub num">{{ number_format($plan->dueSoonAmount(), 2) }} ر.س</div></div>
        @endif
    </div>

    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>القسط</th>
                    <th>تاريخ الاستحقاق</th>
                    <th>المبلغ</th>
                    <th>الحالة</th>
                    <th>تاريخ التحصيل</th>
                    <th>طريقة الدفع</th>
                    <th>التحصيل</th>
                </tr>
            </thead>
            <tbody>
                @foreach($plan->installments as $inst)
                    <tr class="{{ $inst->isOverdue() ? 'row-overdue' : '' }}">
                        <td class="num">{{ $inst->sequence }} / {{ $plan->installments_count }}</td>
                        <td class="num">{{ $inst->due_date->format('Y-m-d') }}</td>
                        <td class="num">{{ number_format($inst->amount, 2) }} ر.س</td>
                        <td><span class="badge {{ $inst->statusBadge() }}">{{ $inst->statusLabel() }}</span></td>
                        <td class="num">{{ $inst->paid_date?->format('Y-m-d') ?? '—' }}</td>
                        <td>{{ $inst->payment ? (['cash' => 'نقدي', 'bank' => 'بنكي', 'transfer' => 'تحويل', 'mada' => 'مدى'][$inst->payment->method] ?? $inst->payment->method) : '—' }}</td>
                        <td>
                            @if($inst->status === 'pending' && $plan->status === 'active' && auth()->user()?->hasPermission('sales.manage'))
                                <form method="POST" action="{{ route('installments.collect', $inst) }}" style="display:inline-flex; gap:6px; align-items:center">
                                    @csrf
                                    <input type="hidden" name="amount" value="{{ number_format($inst->amount, 2, '.', '') }}">
                                    <select name="method" class="form-control" style="width:auto; padding:4px 8px" required>
                                        <option value="cash">نقدي</option>
                                        <option value="bank">بنكي</option>
                                        <option value="transfer">تحويل</option>
                                        <option value="mada">مدى</option>
                                    </select>
                                    <button type="submit" class="btn btn-sm btn-primary">تحصيل {{ number_format($inst->amount, 2) }} ر.س</button>
                                </form>
                            @elseif($inst->status === 'paid')
                                <span class="muted">✓ مُحصَّل</span>
                            @else
                                <span class="muted">—</span>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot>
                <tr><td colspan="2">الإجمالي</td><td class="num">{{ number_format($plan->installments->sum('amount'), 2) }} ر.س</td><td colspan="4"></td></tr>
            </tfoot>
        </table>
    </div>
    <p class="hint">التحصيل يكون بالترتيب وبمبلغ القسط بالضبط — كل تحصيل يسجَّل دفعة على الفاتورة (قيد يومي + تحديث رصيد العميل وحالة الفاتورة).</p>

    <div class="mt">
        <a href="{{ route('sales.invoices.show', $plan->invoice) }}" class="btn">عرض الفاتورة</a>
        <a href="{{ route('installments.index') }}" class="btn">عودة للخطط</a>
    </div>
</div>
@endsection
