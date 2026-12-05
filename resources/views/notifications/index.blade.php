@extends('layouts.app')

@section('title', 'مركز الإشعارات')

@section('content')
<div class="card">
    <div class="card-head">
        <div>
            <h2>🔔 مركز الإشعارات</h2>
            <p class="muted">تنبيهات مولَّدة من بياناتك الحقيقية: مخزون منخفض، فواتير متأخرة، رواتب مستحقة، أقساط متأخرة.</p>
        </div>
        <form method="POST" action="{{ route('notifications.scan') }}">
            @csrf
            <button type="submit" class="btn btn-primary">🔍 فحص التنبيهات الآن</button>
        </form>
    </div>

    <div class="grid-kpi" style="margin-bottom:16px;">
        <div class="kpi">
            <span class="kpi-label">غير مقروءة</span>
            <strong>{{ $unreadCount }}</strong>
        </div>
        @foreach(\App\Models\Notification::TYPES as $key => $label)
            <div class="kpi">
                <span class="kpi-label">{{ $label }}</span>
                <strong>{{ $countsByType[$key] ?? 0 }}</strong>
            </div>
        @endforeach
    </div>

    <form method="GET" action="{{ route('notifications.index') }}" class="filter-row">
        <select name="type" class="form-control" onchange="this.form.submit()">
            <option value="all" {{ $type === 'all' ? 'selected' : '' }}>كل الأنواع</option>
            @foreach(\App\Models\Notification::TYPES as $key => $label)
                <option value="{{ $key }}" {{ $type === $key ? 'selected' : '' }}>{{ $label }}</option>
            @endforeach
        </select>
        <select name="status" class="form-control" onchange="this.form.submit()">
            <option value="all" {{ $status === 'all' ? 'selected' : '' }}>الكل (مقروءة وغير مقروءة)</option>
            <option value="unread" {{ $status === 'unread' ? 'selected' : '' }}>غير مقروءة فقط</option>
            <option value="read" {{ $status === 'read' ? 'selected' : '' }}>مقروءة فقط</option>
        </select>
        @if($unreadCount > 0)
            <button type="submit" form="mark-all-read" class="btn">✓ تعليم الكل كمقروء</button>
        @endif
    </form>
    <form id="mark-all-read" method="POST" action="{{ route('notifications.read-all') }}" style="display:none">@csrf</form>

    <p class="alert" style="margin-top:14px;">📧 البريد الإلكتروني في هذه البيئة يعمل بمشغّل <strong>log</strong>: تُسجَّل رسائل التنبيه في سجل النظام ولا تُرسَل فعليًا إلى صندوق وارد. الإشعارات التي أُرسل بريدها تظهر عليها شارة «أُرسل بريد» مع وقت التسجيل.</p>

    @if($notifications->isEmpty())
        <p class="muted" style="padding:18px 4px;">لا توجد إشعارات مطابقة. جرّب «فحص التنبيهات الآن» لتوليد تنبيهات من البيانات الحالية.</p>
    @else
    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>الخطورة</th>
                    <th>النوع</th>
                    <th>التنبيه</th>
                    <th>التاريخ</th>
                    <th>البريد</th>
                    <th>الحالة</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @foreach($notifications as $n)
                <tr class="{{ $n->isRead() ? '' : 'row-unread' }}">
                    <td><span class="badge {{ $n->severityBadge() }}">{{ $n->severityLabel() }}</span></td>
                    <td>{{ $n->typeLabel() }}</td>
                    <td>
                        <strong>{{ $n->title }}</strong>
                        <div class="muted" style="font-size:13.5px;">{{ $n->message }}</div>
                    </td>
                    <td style="white-space:nowrap;">{{ $n->created_at->format('Y-m-d H:i') }}</td>
                    <td>
                        @if($n->email_sent_at)
                            <span class="badge badge-turq">أُرسل بريد {{ $n->email_sent_at->format('H:i') }}</span>
                        @else
                            <span class="muted">—</span>
                        @endif
                    </td>
                    <td>
                        @if($n->isRead())
                            <span class="badge badge-gray">مقروءة</span>
                        @else
                            <span class="badge badge-blue">غير مقروءة</span>
                        @endif
                    </td>
                    <td style="white-space:nowrap;">
                        <a href="{{ route('notifications.go', $n) }}" class="btn btn-sm btn-primary">عرض السجل ←</a>
                        @if(! $n->isRead())
                        <form method="POST" action="{{ route('notifications.read', $n) }}" style="display:inline">
                            @csrf
                            <button type="submit" class="btn btn-sm">✓ مقروء</button>
                        </form>
                        @endif
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <div class="pager">
        @if($notifications->previousPageUrl())
            <a href="{{ $notifications->previousPageUrl() }}" class="btn btn-sm">‹ السابق</a>
        @endif
        <span>صفحة {{ $notifications->currentPage() }} من {{ $notifications->lastPage() }} ({{ $notifications->total() }} إشعارًا)</span>
        @if($notifications->nextPageUrl())
            <a href="{{ $notifications->nextPageUrl() }}" class="btn btn-sm">التالي ›</a>
        @endif
    </div>
    @endif
</div>
@endsection
