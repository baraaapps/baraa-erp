<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head><meta charset="UTF-8"><title>{{ $notification->title }}</title></head>
<body style="font-family:'Segoe UI',Tahoma,sans-serif; background:#F1F5F9; margin:0; padding:24px; direction:rtl; text-align:right;">
<div style="max-width:560px; margin:0 auto; background:#fff; border-radius:14px; overflow:hidden; border:1px solid #E2E8F0;">
    <div style="background:#0F2A43; color:#fff; padding:18px 24px;">
        <strong style="font-size:18px;">براعة ERP</strong>
        <span style="color:#14B8A6;"> — {{ $notification->typeLabel() }}</span>
    </div>
    <div style="padding:24px;">
        <h2 style="color:#0F2A43; margin:0 0 12px;">{{ $notification->title }}</h2>
        <p style="color:#0F172A; line-height:1.8;">{{ $notification->message }}</p>
        <p style="color:#64748B; font-size:13px;">تاريخ التنبيه: {{ $notification->created_at->format('Y-m-d H:i') }}</p>
        @if($notification->url)
            <p><a href="{{ url($notification->url) }}" style="display:inline-block; background:#14B8A6; color:#042F2E; font-weight:700; padding:10px 20px; border-radius:10px; text-decoration:none;">عرض السجل المرتبط</a></p>
        @endif
        <p style="color:#64748B; font-size:12px; border-top:1px solid #E2E8F0; padding-top:12px;">هذا بريد آلي من نظام براعة ERP. في بيئة التطوير الحالية يُسجَّل البريد في سجل النظام (مشغّل log) ولا يُرسَل فعليًا إلى صندوق وارد.</p>
    </div>
</div>
</body>
</html>
