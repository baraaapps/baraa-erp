<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>تسجيل الدخول — براعة ERP</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
</head>
<body>
<div class="auth-page">
    <div class="auth-card">
        <div class="auth-brand">
            <span class="brand-mark">ب</span>
            <div>
                <strong>براعة ERP</strong>
                <small>نظام إدارة الأعمال</small>
            </div>
        </div>
        <h1>تسجيل الدخول</h1>
        <p class="muted small">سجّل دخولك للوصول إلى لوحة التحكم والوحدات حسب صلاحياتك.</p>

        @if($errors->any())
            <div class="alert alert-danger">
                <ul>@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
            </div>
        @endif

        <form method="POST" action="{{ route('login.attempt') }}">
            @csrf
            <div class="form-group mb">
                <label for="email">البريد الإلكتروني</label>
                <input type="email" id="email" name="email" class="form-control" value="{{ old('email') }}" required autofocus dir="ltr" style="text-align:right">
            </div>
            <div class="form-group mb">
                <label for="password">كلمة المرور</label>
                <input type="password" id="password" name="password" class="form-control" required>
            </div>
            <div class="form-group mb">
                <label class="remember"><input type="checkbox" name="remember" value="1"> تذكرني</label>
            </div>
            <button type="submit" class="btn btn-primary auth-submit">دخول</button>
        </form>

        <div class="demo-accounts">
            <strong>حسابات تجريبية</strong>
            <div class="table-wrap">
            <table class="table">
                <thead><tr><th>الدور</th><th>البريد الإلكتروني</th><th>كلمة المرور</th></tr></thead>
                <tbody>
                    <tr><td>مدير النظام</td><td class="num">admin@baraaapps.com</td><td class="num">admin123</td></tr>
                    <tr><td>محاسب</td><td class="num">accountant@baraaapps.com</td><td class="num">accountant123</td></tr>
                    <tr><td>أمين مستودع</td><td class="num">warehouse@baraaapps.com</td><td class="num">warehouse123</td></tr>
                    <tr><td>مندوب مبيعات</td><td class="num">sales@baraaapps.com</td><td class="num">sales123</td></tr>
                </tbody>
            </table>
            </div>
            <p class="small muted">كلمات مرور تجريبية — غيّرها قبل الاستخدام في الإنتاج.</p>
        </div>
    </div>
    <p class="auth-foot">براعة ERP — مشروع مفتوح المصدر تحت رخصة MIT • {{ config('erp.company.name') }}</p>
</div>
</body>
</html>
