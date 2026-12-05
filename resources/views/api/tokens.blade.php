@extends('layouts.app')

@section('title', 'رموز API')

@section('content')
<div class="card">
    <h2>🔑 رموز API الشخصية</h2>
    <p class="muted">كل رمز ينتمي إليك ويرث صلاحياتك بالضبط — ما لا تستطيع فعله من الويب لا تستطيع فعله عبر الـ API. يُخزَّن هاش الرمز فقط، والنص الكامل يظهر مرة واحدة عند الإنشاء.</p>

    @if($plainToken)
        <div class="alert alert-success">
            <strong>انسخ رمزك الآن — لن يظهر مرة أخرى:</strong>
            <code class="api-token-once">{{ $plainToken }}</code>
        </div>
    @endif

    <form method="POST" action="{{ route('api.tokens.store') }}" class="filter-row">
        @csrf
        <div>
            <label>اسم الرمز</label>
            <input type="text" name="name" class="form-control" placeholder="مثال: تطبيق المتجر" required maxlength="100">
        </div>
        <div>
            <label>تاريخ الانتهاء (اختياري)</label>
            <input type="date" name="expires_at" class="form-control">
        </div>
        <div>
            <label>&nbsp;</label>
            <button type="submit" class="btn btn-primary">إنشاء رمز جديد</button>
        </div>
    </form>
</div>

<div class="card">
    <h3>رموزي</h3>
    @if($tokens->isEmpty())
        <p class="muted">لا توجد رموز بعد — أنشئ أول رمز من النموذج أعلاه.</p>
    @else
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>الاسم</th>
                        <th>أُنشئ</th>
                        <th>آخر استخدام</th>
                        <th>ينتهي</th>
                        <th>الحالة</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($tokens as $token)
                        <tr>
                            <td>{{ $token->name }}</td>
                            <td class="num">{{ $token->created_at->format('Y-m-d H:i') }}</td>
                            <td class="num">{{ $token->last_used_at?->format('Y-m-d H:i') ?? '—' }}</td>
                            <td class="num">{{ $token->expires_at?->format('Y-m-d') ?? 'بلا انتهاء' }}</td>
                            <td>
                                @if($token->isRevoked())
                                    <span class="badge badge-red">ملغى</span>
                                @elseif(!$token->isValid())
                                    <span class="badge badge-amber">منتهٍ</span>
                                @else
                                    <span class="badge badge-green">نشط</span>
                                @endif
                            </td>
                            <td>
                                @if($token->isValid())
                                    <form method="POST" action="{{ route('api.tokens.revoke', $token) }}" onsubmit="return confirm('إلغاء هذا الرمز؟ ستتوقف فورًا كل الطلبات التي تستخدمه.')">
                                        @csrf
                                        <button type="submit" class="btn btn-sm btn-danger">إلغاء</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
    <p class="muted">الاستخدام: أرسل الرمز في الترويسة <code dir="ltr">Authorization: Bearer &lt;token&gt;</code> مع كل طلب إلى <code dir="ltr">/api/v1/...</code> — التفاصيل والأمثلة في <a href="{{ route('api.docs') }}">صفحة التوثيق</a>.</p>
</div>
@endsection
