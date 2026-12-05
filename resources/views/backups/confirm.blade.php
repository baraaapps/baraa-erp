@extends('layouts.app')

@section('title', 'تأكيد الاستعادة')

@section('content')
<div class="card danger-box">
    <h2 style="margin-top:0">⚠️ تأكيد الاستعادة — خطوة أخيرة</h2>
    <p>أنت على وشك استبدال <strong>كل البيانات الحالية</strong> بمحتوى النسخة التالية. تأكد من اسم الملف وتاريخه قبل المتابعة.</p>
    <div class="table-wrap">
        <table class="table">
            <tbody>
                <tr><th style="width:180px">اسم الملف</th><td><code>{{ $info['filename'] }}</code></td></tr>
                <tr><th>الصيغة</th><td>{{ $info['kind'] === 'sql' ? 'ملف SQL (نسخة النظام)' : 'ملف SQLite خام' }}</td></tr>
                <tr><th>الحجم</th><td>{{ $info['size_human'] }}</td></tr>
                <tr><th>الجداول في النسخة</th><td>{{ count($info['tables']) }} جدولًا — منها: {{ implode('، ', array_slice($info['tables'], 0, 8)) }}{{ count($info['tables']) > 8 ? '…' : '' }}</td></tr>
                <tr><th>السجلات في النسخة</th><td>{{ number_format($info['inserts']) }} سجلًا</td></tr>
            </tbody>
        </table>
    </div>
    <p class="muted">✅ قبل تطبيق الاستعادة سيُنشئ النظام نسخة أمان من بياناتك الحالية وتظهر في سجل النسخ الاحتياطية — يمكنك الاستعادة منها لاحقًا إن احتجت.</p>
    <form method="POST" action="{{ route('backups.download') }}" style="display:inline">
        @csrf
        <button type="submit" class="btn btn-navy">⬇️ تنزيل نسخة من البيانات الحالية أولًا</button>
    </form>
</div>

<div class="card">
    <h2 style="margin-top:0">كتابة التأكيد</h2>
    <p>للمتابعة، اكتب كلمة <strong>«استعادة»</strong> في الحقل أدناه ثم اضغط زر الاستعادة.</p>
    <form method="POST" action="{{ route('backups.restore.confirm') }}">
        @csrf
        <input type="hidden" name="token" value="{{ $info['token'] }}">
        <div class="form-group">
            <label for="confirmation">كلمة التأكيد</label>
            <input type="text" id="confirmation" name="confirmation" class="form-control" placeholder="اكتب: استعادة" required autocomplete="off">
        </div>
        <button type="submit" class="btn btn-danger">↩️ نعم، استعد البيانات الآن</button>
        <a href="{{ route('backups.index') }}" class="btn">إلغاء</a>
    </form>
</div>
@endsection
