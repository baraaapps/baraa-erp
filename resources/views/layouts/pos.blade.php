<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title', 'نقاط البيع') — براعة ERP</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
</head>
<body>
<div class="pos-shell">
    <header class="pos-topbar no-print">
        <a href="{{ route('dashboard') }}" class="brand pos-brand">
            <span class="brand-mark">ب</span>
            <span>
                <strong>براعة ERP</strong>
                <small>نقاط البيع</small>
            </span>
        </a>
        <div class="topbar-side">
            <span class="topbar-date">{{ now()->format('Y-m-d') }}</span>
            <a href="{{ route('sales.invoices', ['source' => 'pos']) }}" class="btn btn-sm btn-outline">مبيعات اليوم</a>
            <a href="{{ route('dashboard') }}" class="btn btn-sm btn-outline">لوحة التحكم</a>
            @auth
                <span class="user-chip">{{ auth()->user()->name }}</span>
                <form method="POST" action="{{ route('logout') }}" style="display:inline">
                    @csrf
                    <button type="submit" class="btn btn-sm logout-btn">تسجيل الخروج</button>
                </form>
            @endauth
        </div>
    </header>
    <main class="pos-main">
        @if(session('success'))
            <div class="alert alert-success">{{ session('success') }}</div>
        @endif
        @if($errors->any())
            <div class="alert alert-danger">
                <ul>@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
            </div>
        @endif
        @yield('content')
    </main>
</div>
</body>
</html>
