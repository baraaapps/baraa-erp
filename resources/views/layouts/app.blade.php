<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title', 'لوحة التحكم') — براعة ERP</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
</head>
<body>
<div class="shell">
    <aside class="sidebar">
        <a href="{{ route('dashboard') }}" class="brand">
            <span class="brand-mark">ب</span>
            <span>
                <strong>براعة ERP</strong>
                <small>نظام إدارة الأعمال</small>
            </span>
        </a>
        <nav class="nav">
            @php $me = auth()->user(); @endphp
            <a href="{{ route('dashboard') }}" class="nav-link {{ request()->routeIs('dashboard') ? 'active' : '' }}">🏠 لوحة التحكم</a>
            @if($me?->hasPermission('accounting.view'))
            <div class="nav-group">المحاسبة</div>
            @if(Route::has('accounting.index'))<a href="{{ route('accounting.index') }}" class="nav-link {{ request()->routeIs('accounting.*') ? 'active' : '' }}">📒 دليل الحسابات</a>@endif
            @if(Route::has('accounting.journals'))<a href="{{ route('accounting.journals') }}" class="nav-link">📑 القيود اليومية</a>@endif
            @if(Route::has('accounting.trial-balance'))<a href="{{ route('accounting.trial-balance') }}" class="nav-link">⚖️ ميزان المراجعة</a>@endif
            @if(Route::has('accounting.profit-loss'))<a href="{{ route('accounting.profit-loss') }}" class="nav-link">📈 قائمة الدخل</a>@endif
            @if(Route::has('accounting.balance-sheet'))<a href="{{ route('accounting.balance-sheet') }}" class="nav-link">🏦 الميزانية العمومية</a>@endif
            @if(Route::has('assets.index'))<a href="{{ route('assets.index') }}" class="nav-link {{ request()->routeIs('assets.*') ? 'active' : '' }}">🏢 الأصول الثابتة والإهلاك</a>@endif
            @endif
            @if($me?->hasPermission('accounting.view'))
            <div class="nav-group">التقارير</div>
            @if(Route::has('reports.cash-flow'))<a href="{{ route('reports.cash-flow') }}" class="nav-link {{ request()->routeIs('reports.cash-flow*') ? 'active' : '' }}">💵 التدفقات النقدية</a>@endif
            @if(Route::has('reports.receivables-aging'))<a href="{{ route('reports.receivables-aging') }}" class="nav-link {{ request()->routeIs('reports.receivables-aging*') ? 'active' : '' }}">📊 أعمار ذمم العملاء</a>@endif
            @if(Route::has('reports.payables-aging'))<a href="{{ route('reports.payables-aging') }}" class="nav-link {{ request()->routeIs('reports.payables-aging*') ? 'active' : '' }}">📊 أعمار ذمم الموردين</a>@endif
            @if(Route::has('accounting.trial-balance'))<a href="{{ route('accounting.trial-balance') }}" class="nav-link">⚖️ ميزان المراجعة</a>@endif
            @if(Route::has('accounting.profit-loss'))<a href="{{ route('accounting.profit-loss') }}" class="nav-link">📈 قائمة الدخل</a>@endif
            @if(Route::has('accounting.balance-sheet'))<a href="{{ route('accounting.balance-sheet') }}" class="nav-link">🏦 الميزانية العمومية</a>@endif
            @endif
            @if($me?->hasPermission('inventory.view'))
            <div class="nav-group">المخزون</div>
            @if(Route::has('inventory.products'))<a href="{{ route('inventory.products') }}" class="nav-link {{ request()->routeIs('inventory.*') ? 'active' : '' }}">📦 المنتجات</a>@endif
            @if(Route::has('inventory.warehouses'))<a href="{{ route('inventory.warehouses') }}" class="nav-link">🏬 المستودعات</a>@endif
            @if(Route::has('inventory.movements'))<a href="{{ route('inventory.movements') }}" class="nav-link">🔄 حركات المخزون</a>@endif
            @endif
            @if($me?->hasPermission('sales.view'))
            <div class="nav-group">المبيعات</div>
            @if(Route::has('sales.customers'))<a href="{{ route('sales.customers') }}" class="nav-link {{ request()->routeIs('sales.*') ? 'active' : '' }}">👥 العملاء</a>@endif
            @if(Route::has('sales.quotations'))<a href="{{ route('sales.quotations') }}" class="nav-link">📝 عروض الأسعار</a>@endif
            @if(Route::has('sales.invoices'))<a href="{{ route('sales.invoices') }}" class="nav-link">🧾 الفواتير</a>@endif
            @if(Route::has('pos.index'))<a href="{{ route('pos.index') }}" class="nav-link {{ request()->routeIs('pos.*') ? 'active' : '' }}">🛒 نقاط البيع</a>@endif
            @if(Route::has('sales.returns'))<a href="{{ route('sales.returns') }}" class="nav-link {{ request()->routeIs('sales.returns*') ? 'active' : '' }}">↩️ المرتجعات والإشعارات الدائنة</a>@endif
            @if(Route::has('installments.index'))<a href="{{ route('installments.index') }}" class="nav-link {{ request()->routeIs('installments.*') ? 'active' : '' }}">📅 خطط التقسيط</a>@endif
            @if(Route::has('pricing.price-lists'))<a href="{{ route('pricing.price-lists') }}" class="nav-link {{ request()->routeIs('pricing.price-lists*') ? 'active' : '' }}">💰 قوائم الأسعار</a>@endif
            @if(Route::has('pricing.discount-rules'))<a href="{{ route('pricing.discount-rules') }}" class="nav-link {{ request()->routeIs('pricing.discount-rules*') ? 'active' : '' }}">🏷️ قواعد الخصم</a>@endif
            @if(Route::has('pricing.promotions'))<a href="{{ route('pricing.promotions') }}" class="nav-link {{ request()->routeIs('pricing.promotions*') ? 'active' : '' }}">🎉 العروض الترويجية</a>@endif
            @endif
            @if($me?->hasPermission('purchases.view'))
            <div class="nav-group">المشتريات</div>
            @if(Route::has('purchases.suppliers'))<a href="{{ route('purchases.suppliers') }}" class="nav-link {{ request()->routeIs('purchases.*') ? 'active' : '' }}">🏭 الموردون</a>@endif
            @if(Route::has('purchases.orders'))<a href="{{ route('purchases.orders') }}" class="nav-link">🛒 أوامر الشراء</a>@endif
            @if(Route::has('purchases.bills'))<a href="{{ route('purchases.bills') }}" class="nav-link">🧾 فواتير الموردين</a>@endif
            @if(Route::has('purchases.returns'))<a href="{{ route('purchases.returns') }}" class="nav-link {{ request()->routeIs('purchases.returns*') ? 'active' : '' }}">↩️ المرتجعات والإشعارات المدينة</a>@endif
            @endif
            @if($me?->hasPermission('hr.view'))
            <div class="nav-group">الموارد البشرية</div>
            @if(Route::has('hr.employees'))<a href="{{ route('hr.employees') }}" class="nav-link {{ request()->routeIs('hr.*') ? 'active' : '' }}">🧑‍💼 الموظفون</a>@endif
            @if(Route::has('hr.attendance'))<a href="{{ route('hr.attendance') }}" class="nav-link">🕐 الحضور</a>@endif
            @if(Route::has('hr.leaves'))<a href="{{ route('hr.leaves') }}" class="nav-link">🌴 الإجازات</a>@endif
            @if(Route::has('hr.payrolls'))<a href="{{ route('hr.payrolls') }}" class="nav-link">💰 الرواتب</a>@endif
            @if(Route::has('hr.advances'))<a href="{{ route('hr.advances') }}" class="nav-link">🏦 سلف الرواتب</a>@endif
            @if(Route::has('hr.deductions'))<a href="{{ route('hr.deductions') }}" class="nav-link">✂️ الخصومات</a>@endif
            @endif
            @if($me?->hasPermission('zatca.view'))
            <div class="nav-group">الفوترة الإلكترونية</div>
            @if(Route::has('zatca.example'))<a href="{{ route('zatca.example') }}" class="nav-link">🔳 مثال فاتورة ZATCA</a>@endif
            @endif
            @if($me?->hasPermission('audit.view'))
            <div class="nav-group">الإدارة</div>
            @if(Route::has('audit.index'))<a href="{{ route('audit.index') }}" class="nav-link {{ request()->routeIs('audit.*') ? 'active' : '' }}">🕵️ سجل التدقيق</a>@endif
            @if($me?->hasPermission('backups.manage') && Route::has('backups.index'))<a href="{{ route('backups.index') }}" class="nav-link {{ request()->routeIs('backups.*') ? 'active' : '' }}">💾 النسخ الاحتياطي والاستعادة</a>@endif
            @endif
            <div class="nav-group">واجهة برمجة التطبيقات</div>
            @if(Route::has('api.tokens'))<a href="{{ route('api.tokens') }}" class="nav-link {{ request()->routeIs('api.tokens*') ? 'active' : '' }}">🔑 رموز API</a>@endif
            @if(Route::has('api.docs'))<a href="{{ route('api.docs') }}" class="nav-link {{ request()->routeIs('api.docs') ? 'active' : '' }}">📖 توثيق API</a>@endif
            @if(Route::has('notifications.index'))<a href="{{ route('notifications.index') }}" class="nav-link {{ request()->routeIs('notifications.*') ? 'active' : '' }}">🔔 الإشعارات @if(($bellUnread ?? 0) > 0)<span class="badge badge-red">{{ $bellUnread }}</span>@endif</a>@endif
        </nav>
        <div class="sidebar-foot">
            <span>{{ config('erp.company.name') }}</span>
            <small>الرياض — المملكة العربية السعودية</small>
        </div>
    </aside>
    <main class="main">
        <header class="topbar">
            <h1>@yield('title', 'لوحة التحكم')</h1>
            <div class="topbar-side">
                <span class="topbar-date">{{ now()->format('Y-m-d') }}</span>
                @auth
                    @if(Route::has('notifications.index') && isset($bellUnread))
                    <details class="bell">
                        <summary class="bell-btn" title="الإشعارات">🔔
                            @if($bellUnread > 0)<span class="bell-badge">{{ $bellUnread }}</span>@endif
                        </summary>
                        <div class="bell-drop">
                            <div class="bell-drop-head"><strong>أحدث الإشعارات</strong><a href="{{ route('notifications.index') }}">عرض الكل ←</a></div>
                            @forelse($bellLatest ?? [] as $bn)
                                <a href="{{ route('notifications.go', $bn) }}" class="bell-item">
                                    <span class="badge {{ $bn->severityBadge() }}">{{ $bn->severityLabel() }}</span>
                                    <span><strong>{{ $bn->title }}</strong><small class="muted">{{ $bn->created_at->format('Y-m-d H:i') }}</small></span>
                                </a>
                            @empty
                                <p class="muted bell-empty">لا توجد إشعارات غير مقروءة.</p>
                            @endforelse
                        </div>
                    </details>
                    @endif
                    <span class="user-chip">{{ auth()->user()->name }} <small>{{ auth()->user()->rolesLabel() }}</small></span>
                    <form method="POST" action="{{ route('logout') }}" style="display:inline">
                        @csrf
                        <button type="submit" class="btn btn-sm logout-btn">تسجيل الخروج</button>
                    </form>
                @endauth
            </div>
        </header>
        @if(session('success'))
            <div class="alert alert-success">{{ session('success') }}</div>
        @endif
        @if($errors->any())
            <div class="alert alert-danger">
                <ul>@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
            </div>
        @endif
        @yield('content')
        <footer class="footer">براعة ERP — مشروع مفتوح المصدر تحت رخصة MIT • {{ config('erp.company.name') }}</footer>
    </main>
</div>
</body>
</html>
