{{--
    ZATCA QR block (module F).
    Receives: $tlv (base64 TLV string), $qrSvg (QR SVG string, may be '').
    Optional: $seller, $vatNumber, $total, $vatAmount — default to the
    demo company from config/erp.php when not passed.
--}}
@php
    $seller = $seller ?? config('erp.company.name');
    $vatNumber = $vatNumber ?? config('erp.company.vat_number');
@endphp
<div class="qr-box">
    <strong>الفاتورة الإلكترونية — ZATCA</strong>
    @if(!empty($qrSvg))
        <div class="qr-image" style="margin:12px auto; direction:ltr">{!! $qrSvg !!}</div>
    @else
        <p class="sub">تعذّر توليد رمز QR — بيانات TLV:</p>
        <code>{{ $tlv }}</code>
    @endif
    <table class="table" style="margin-top:12px; text-align:right">
        <tbody>
            <tr><th>البائع</th><td>{{ $seller }}</td></tr>
            <tr><th>الرقم الضريبي</th><td class="num" dir="ltr">{{ $vatNumber }}</td></tr>
            @isset($total)
                <tr><th>الإجمالي شامل الضريبة</th><td class="num">{{ number_format($total, 2) }} ر.س</td></tr>
            @endisset
            @isset($vatAmount)
                <tr><th>ضريبة القيمة المضافة (15%)</th><td class="num">{{ number_format($vatAmount, 2) }} ر.س</td></tr>
            @endisset
        </tbody>
    </table>
    @if(!empty($qrSvg))
        <code>{{ $tlv }}</code>
    @endif
</div>
