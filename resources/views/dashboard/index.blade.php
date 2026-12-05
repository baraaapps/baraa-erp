@extends('layouts.app')

@section('title', 'لوحة التحكم')

@section('content')
<div class="hero">
    <h2>مرحباً بك في براعة ERP 👋</h2>
    <p>نظام إدارة أعمال عربي مفتوح المصدر — محاسبة، مخزون، مبيعات، مشتريات، موارد بشرية، وفوترة إلكترونية ZATCA.</p>
</div>

<div class="grid-kpi">
    <div class="kpi turq"><div class="kpi-label">إيرادات هذا الشهر</div><div class="kpi-value num">{{ number_format($kpis['revenue'] ?? 0, 2) }} <small>ر.س</small></div></div>
    <div class="kpi red"><div class="kpi-label">مصروفات هذا الشهر</div><div class="kpi-value num">{{ number_format($kpis['expenses'] ?? 0, 2) }} <small>ر.س</small></div></div>
    <div class="kpi green"><div class="kpi-label">قيمة المخزون</div><div class="kpi-value num">{{ number_format($kpis['stockValue'] ?? 0, 2) }} <small>ر.س</small></div></div>
    <div class="kpi amber"><div class="kpi-label">مستحقات العملاء</div><div class="kpi-value num">{{ number_format($kpis['receivables'] ?? 0, 2) }} <small>ر.س</small></div></div>
    <div class="kpi"><div class="kpi-label">مستحقات الموردين</div><div class="kpi-value num">{{ number_format($kpis['payables'] ?? 0, 2) }} <small>ر.س</small></div></div>
    <div class="kpi"><div class="kpi-label">منتجات منخفضة المخزون</div><div class="kpi-value num">{{ $kpis['lowStock'] ?? 0 }}</div></div>
    @if(auth()->user()?->hasPermission('sales.view') && Route::has('installments.index'))
        <div class="kpi red"><div class="kpi-label">أقساط متأخرة</div><div class="kpi-value num">{{ $kpis['installments']['overdue_count'] ?? 0 }} <small>قسط</small></div><div class="kpi-sub num">{{ number_format($kpis['installments']['overdue_amount'] ?? 0, 2) }} ر.س — <a href="{{ route('installments.index', ['status' => 'overdue']) }}">عرضها</a></div></div>
        <div class="kpi amber"><div class="kpi-label">أقساط مستحقة خلال 7 أيام</div><div class="kpi-value num">{{ $kpis['installments']['due_soon_count'] ?? 0 }} <small>قسط</small></div><div class="kpi-sub num">{{ number_format($kpis['installments']['due_soon_amount'] ?? 0, 2) }} ر.س — <a href="{{ route('installments.index') }}">كل الخطط</a></div></div>
    @endif
</div>

<div class="grid-2">
    <div class="card">
        <h2>أحدث الفواتير</h2>
        @if($recentInvoices->isEmpty())
            <p class="empty">لا توجد فواتير بعد.</p>
        @else
            <table class="table">
                <thead><tr><th>الرقم</th><th>العميل</th><th>الإجمالي</th><th>الحالة</th></tr></thead>
                <tbody>
                @foreach($recentInvoices as $inv)
                    <tr>
                        <td class="num">{{ $inv->number }}</td>
                        <td>{{ $inv->customer->name ?? '—' }}</td>
                        <td class="num">{{ number_format($inv->total, 2) }} ر.س</td>
                        <td><span class="badge {{ \App\Http\Controllers\SalesController::invoiceStatusBadge($inv->status) }}">{{ \App\Http\Controllers\SalesController::invoiceStatusLabel($inv->status) }}</span></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @endif
    </div>
    <div class="card">
        <h2>إيرادات آخر 6 أشهر</h2>
        @php $maxRevenue = max(1, collect($monthlyRevenue)->max('total')); @endphp
        <div class="bar-chart-wrap">
            <div class="bar-chart">
                @foreach($monthlyRevenue as $month)
                    <div class="bar" style="height: {{ max(2, round($month['total'] / $maxRevenue * 100)) }}%" title="{{ $month['label'] }}: {{ number_format($month['total'], 2) }} ر.س">
                        <span>{{ $month['label'] }}</span>
                    </div>
                @endforeach
            </div>
        </div>
        <p class="sub">الإجمالي خلال 6 أشهر: <strong class="num">{{ number_format(collect($monthlyRevenue)->sum('total'), 2) }} ر.س</strong></p>
    </div>
</div>

<div class="card">
    <h2>جولة تعريفية</h2>
    <p class="sub">ابدأ من هنا لاستكشاف وحدات النظام:</p>
    <ul>
        @if(Route::has('accounting.index'))<li><a href="{{ route('accounting.index') }}">📒 المحاسبة — دليل الحسابات وميزان المراجعة</a></li>@endif
        @if(Route::has('inventory.products'))<li><a href="{{ route('inventory.products') }}">📦 المخزون — المنتجات والمستودعات</a></li>@endif
        @if(Route::has('sales.invoices'))<li><a href="{{ route('sales.invoices') }}">🧾 المبيعات — الفواتير وعروض الأسعار</a></li>@endif
        @if(Route::has('purchases.orders'))<li><a href="{{ route('purchases.orders') }}">🛒 المشتريات — أوامر الشراء وفواتير الموردين</a></li>@endif
        @if(Route::has('hr.employees'))<li><a href="{{ route('hr.employees') }}">🧑‍💼 الموارد البشرية — الموظفون والرواتب</a></li>@endif
        @if(Route::has('zatca.example'))<li><a href="{{ route('zatca.example') }}">🔳 الفوترة الإلكترونية — مثال فاتورة ZATCA</a></li>@endif
    </ul>
</div>
@endsection
