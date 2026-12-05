<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>غير مصرّح — براعة ERP</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
</head>
<body>
<div class="auth-page">
    <div class="auth-card error-card">
        <div class="error-code">403</div>
        <h1>غير مصرّح بالوصول</h1>
        <p class="muted">هذه الصفحة خارج صلاحيات حسابك الحالي. إن كنت تحتاج الوصول إليها، تواصل مع مدير النظام لمنحك الصلاحية المناسبة.</p>
        <div class="error-actions">
            <a href="{{ route('dashboard') }}" class="btn btn-primary">العودة للوحة التحكم</a>
            @auth
                <form method="POST" action="{{ route('logout') }}" style="display:inline">
                    @csrf
                    <button type="submit" class="btn">تسجيل الخروج</button>
                </form>
            @else
                <a href="{{ route('login') }}" class="btn">تسجيل الدخول</a>
            @endauth
        </div>
    </div>
</div>
</body>
</html>
