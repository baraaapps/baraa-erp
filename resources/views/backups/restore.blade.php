@extends('layouts.app')

@section('title', 'استعادة نسخة احتياطية')

@section('content')
<div class="card">
    <h2 style="margin-top:0">استعادة نسخة احتياطية</h2>
    <div class="alert alert-danger">
        <strong>تنبيه:</strong> الاستعادة تستبدل <strong>كل</strong> البيانات الحالية (العملاء، الفواتير، المخزون، الرواتب…) بالبيانات الموجودة في ملف النسخة. قبل تطبيق الاستعادة يُنشئ النظام تلقائيًا نسخة أمان من بياناتك الحالية وتظهر في سجل النسخ الاحتياطية.
    </div>
    <form method="POST" action="{{ route('backups.restore.upload') }}" enctype="multipart/form-data">
        @csrf
        <div class="form-group">
            <label for="backup_file">ملف النسخة الاحتياطية</label>
            <input type="file" id="backup_file" name="backup_file" class="form-control" accept=".sql,.sqlite" required>
            <small class="muted">الصيغ المقبولة: ‎.sql‎ (نسخة يولّدها النظام) أو ‎.sqlite‎ (نسخة خام من ملف القاعدة). الحد الأقصى 50 م.ب.</small>
        </div>
        <button type="submit" class="btn btn-primary">فحص الملف والمتابعة ←</button>
        <a href="{{ route('backups.index') }}" class="btn">إلغاء</a>
    </form>
</div>

<div class="card">
    <h2 style="margin-top:0">قبل أن تستعيد…</h2>
    <p class="muted">يُنصح دائمًا بتنزيل نسخة احتياطية من بياناتك الحالية قبل الاستعادة، حتى لو أنشأ النظام نسخة أمان تلقائيًا.</p>
    <form method="POST" action="{{ route('backups.download') }}" style="display:inline">
        @csrf
        <button type="submit" class="btn btn-navy">⬇️ تنزيل نسخة من البيانات الحالية أولًا</button>
    </form>
</div>
@endsection
