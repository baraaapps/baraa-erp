@extends('layouts.app')

@section('title', 'النسخ الاحتياطي والاستعادة')

@section('content')
<div class="grid-kpi">
    <div class="kpi turq">
        <div class="kpi-label">عدد النسخ المحفوظة</div>
        <div class="kpi-value">{{ count($backups) }}</div>
        <div class="kpi-note">تُحفظ خارج الجذر العام في storage/app/backups</div>
    </div>
    <div class="kpi green">
        <div class="kpi-label">أحدث نسخة</div>
        <div class="kpi-value" style="font-size:20px">{{ $backups[0]['created_at'] ?? '—' }}</div>
        <div class="kpi-note">{{ $backups[0]['filename'] ?? 'لا توجد نسخ بعد — أنشئ أول نسخة الآن' }}</div>
    </div>
    <div class="kpi amber">
        <div class="kpi-label">نسخ الأمان</div>
        <div class="kpi-value">{{ collect($backups)->where('type', 'safety')->count() }}</div>
        <div class="kpi-note">تُنشأ تلقائيًا قبل كل استعادة</div>
    </div>
</div>

<div class="card">
    <h2 style="margin-top:0">النسخ الاحتياطي</h2>
    <p class="muted">نسخة كاملة من قاعدة البيانات الحالية (المخطط + كل البيانات) بصيغة SQL، باسم مؤرَّخ. تُحفظ نسخة في السجل أدناه وتُنزَّل نسخة منها فورًا.</p>
    <form method="POST" action="{{ route('backups.download') }}" style="display:inline">
        @csrf
        <button type="submit" class="btn btn-primary">⬇️ تنزيل نسخة احتياطية الآن</button>
    </form>
    <a href="{{ route('backups.restore') }}" class="btn btn-danger">↩️ استعادة نسخة احتياطية…</a>
    <p class="muted" style="margin-top:12px">⚠️ الاستعادة تستبدل كل البيانات الحالية بالبيانات الموجودة في النسخة، ولا يمكن التراجع عنها إلا بنسخة الأمان التي تُنشأ تلقائيًا قبل الاستعادة.</p>
</div>

<div class="card">
    <h2 style="margin-top:0">سجل النسخ الاحتياطية</h2>
    @if(count($backups) === 0)
        <p class="muted">لا توجد نسخ احتياطية محفوظة بعد.</p>
    @else
    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>اسم الملف</th>
                    <th>النوع</th>
                    <th>التاريخ</th>
                    <th>الحجم</th>
                    <th>أُنشئت بواسطة</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @foreach($backups as $b)
                <tr>
                    <td><code>{{ $b['filename'] }}</code></td>
                    <td><span class="badge {{ $b['type'] === 'safety' ? 'badge-amber' : 'badge-green' }}">{{ $b['type_label'] }}</span></td>
                    <td>{{ $b['created_at'] }}</td>
                    <td>{{ $b['size_human'] }}</td>
                    <td>{{ $b['created_by_name'] }}</td>
                    <td><a href="{{ route('backups.download-stored', $b['filename']) }}" class="btn btn-sm btn-outline">تنزيل</a></td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    @endif
</div>
@endsection
