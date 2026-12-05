@extends('layouts.app')

@section('title', 'خطط التقسيط')

@section('content')
<div class="card">
    <div class="card-head">
        <div>
            <h2>خطط التقسيط</h2>
            <p class="sub">أقساط شهرية متساوية على الفواتير المصدرة — التحصيل عبر دفعة الفاتورة نفسها (قيود ورصيد عميل صحيحان).</p>
        </div>
        @if(auth()->user()?->hasPermission('sales.manage'))
            <a href="{{ route('installments.create') }}" class="btn btn-primary">+ خطة تقسيط جديدة</a>
        @endif
    </div>

    <div class="grid-kpi">
        <div class="kpi red">
            <div class="kpi-label">أقساط متأخرة</div>
            <div class="kpi-value num">{{ $summary['overdue_count'] }} <small>قسط</small></div>
            <div class="kpi-sub num">{{ number_format($summary['overdue_amount'], 2) }} ر.س</div>
        </div>
        <div class="kpi amber">
            <div class="kpi-label">مستحقة خلال 7 أيام</div>
            <div class="kpi-value num">{{ $summary['due_soon_count'] }} <small>قسط</small></div>
            <div class="kpi-sub num">{{ number_format($summary['due_soon_amount'], 2) }} ر.س</div>
        </div>
    </div>

    <div class="filter-row">
        <a href="{{ route('installments.index') }}" class="btn btn-sm {{ $filter === 'all' ? 'btn-primary' : '' }}">الكل</a>
        <a href="{{ route('installments.index', ['status' => 'active']) }}" class="btn btn-sm {{ $filter === 'active' ? 'btn-primary' : '' }}">نشطة</a>
        <a href="{{ route('installments.index', ['status' => 'overdue']) }}" class="btn btn-sm {{ $filter === 'overdue' ? 'btn-primary' : '' }}">فيها قسط متأخر</a>
        <a href="{{ route('installments.index', ['status' => 'completed']) }}" class="btn btn-sm {{ $filter === 'completed' ? 'btn-primary' : '' }}">مكتملة</a>
    </div>

    @if($plans->isEmpty())
        <p class="empty">لا توجد خطط تقسيط بعد.</p>
    @else
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>الخطة</th>
                        <th>الفاتورة</th>
                        <th>العميل</th>
                        <th>عدد الأقساط</th>
                        <th>المبلغ المموَّل</th>
                        <th>المُحصَّل</th>
                        <th>المتبقي</th>
                        <th>أقساط متأخرة</th>
                        <th>الحالة</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($plans as $plan)
                        @php $overdue = $plan->overdueInstallments(); @endphp
                        <tr class="{{ $overdue->isNotEmpty() ? 'row-overdue' : '' }}">
                            <td><a href="{{ route('installments.show', $plan) }}">{{ $plan->number }}</a></td>
                            <td><a href="{{ route('sales.invoices.show', $plan->invoice) }}">{{ $plan->invoice->number ?? '—' }}</a></td>
                            <td>{{ $plan->customer->name ?? '—' }}</td>
                            <td class="num">{{ $plan->installments_count }}</td>
                            <td class="num">{{ number_format($plan->total_amount, 2) }} ر.س</td>
                            <td class="num">{{ number_format($plan->collectedAmount(), 2) }} ر.س</td>
                            <td class="num">{{ number_format($plan->remainingAmount(), 2) }} ر.س</td>
                            <td class="num">
                                @if($overdue->isNotEmpty())
                                    <span class="badge badge-red">{{ $overdue->count() }} متأخر ({{ number_format($plan->overdueAmount(), 2) }} ر.س)</span>
                                @else
                                    —
                                @endif
                            </td>
                            <td>
                                <span class="badge {{ $plan->displayStatus() === 'completed' ? 'badge-green' : ($plan->displayStatus() === 'overdue' ? 'badge-red' : '') }}">{{ $plan->displayStatusLabel() }}</span>
                            </td>
                            <td><a href="{{ route('installments.show', $plan) }}" class="btn btn-sm">عرض الخطة</a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @if($plans->hasPages())
            <div class="pager">
                @if($plans->previousPageUrl())<a href="{{ $plans->previousPageUrl() }}" class="btn btn-sm">← السابق</a>@endif
                <span>صفحة {{ $plans->currentPage() }} من {{ $plans->lastPage() }}</span>
                @if($plans->nextPageUrl())<a href="{{ $plans->nextPageUrl() }}" class="btn btn-sm">التالي →</a>@endif
            </div>
        @endif
    @endif
</div>
@endsection
