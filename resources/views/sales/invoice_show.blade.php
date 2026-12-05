@extends('layouts.app')

@section('title', 'الفاتورة '.$invoice->number)

@section('content')
<div class="card">
    <div class="card-head">
        <div>
            <h2>فاتورة {{ $invoice->number }}</h2>
            <p class="sub">
                {{ $invoice->customer->name ?? '—' }}
                — {{ $invoice->date->format('Y-m-d') }}
                — الاستحقاق {{ $invoice->due_date?->format('Y-m-d') ?? '—' }}
                @if($invoice->quotation) — من عرض السعر {{ $invoice->quotation->number }} @endif
            </p>
        </div>
        <span class="badge {{ \App\Http\Controllers\SalesController::invoiceStatusBadge($invoice->status) }}">{{ \App\Http\Controllers\SalesController::invoiceStatusLabel($invoice->status) }}</span>
        @if($invoice->isPos())
            <span class="badge badge-turq">نقاط بيع</span>
            <a href="{{ route('pos.receipt', $invoice) }}" class="btn btn-sm btn-outline">🖨️ الإيصال</a>
        @endif
        @if($invoice->returnStatus() !== 'none')
            <span class="badge {{ $invoice->returnStatus() === 'full' ? 'badge-red' : 'badge-amber' }}">{{ $invoice->returnStatusLabel() }} ({{ number_format($invoice->returned_amount, 2) }} ر.س)</span>
        @endif
    </div>

    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>البيان</th>
                    <th>المنتج</th>
                    <th>الكمية</th>
                    <th>سعر الوحدة</th>
                    <th>الخصم</th>
                    <th>الضريبة %</th>
                    <th>صافي البند</th>
                </tr>
            </thead>
            <tbody>
                @foreach($invoice->lines as $line)
                    <tr>
                        <td>{{ $line->description }}</td>
                        <td>{{ $line->product->name ?? '—' }}</td>
                        <td class="num">{{ $line->quantity }}</td>
                        <td class="num">{{ number_format($line->unit_price, 2) }} ر.س</td>
                        <td class="num">
                            @if($line->discount_percent > 0)
                                <span class="badge badge-turq">{{ number_format($line->discount_percent, 2) }}%</span><br>
                                <span class="muted">− {{ number_format($line->discount_amount, 2) }} ر.س</span>
                            @else
                                —
                            @endif
                        </td>
                        <td class="num">{{ number_format($line->vat_rate, 2) }}%</td>
                        <td class="num">{{ number_format($line->line_total, 2) }} ر.س</td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot>
                <tr><td colspan="6">الصافي قبل الخصم</td><td class="num">{{ number_format($invoice->subtotal, 2) }} ر.س</td></tr>
                @if($invoice->discount_amount > 0)
                    <tr><td colspan="6">إجمالي الخصم</td><td class="num">− {{ number_format($invoice->discount_amount, 2) }} ر.س</td></tr>
                    <tr><td colspan="6">الصافي بعد الخصم</td><td class="num">{{ number_format($invoice->netSubtotal(), 2) }} ر.س</td></tr>
                @endif
                <tr><td colspan="6">ضريبة القيمة المضافة (15%)</td><td class="num">{{ number_format($invoice->vat_amount, 2) }} ر.س</td></tr>
                <tr><td colspan="6">الإجمالي</td><td class="num">{{ number_format($invoice->total, 2) }} ر.س</td></tr>
                <tr><td colspan="6">المدفوع</td><td class="num">{{ number_format($invoice->paid_amount, 2) }} ر.س</td></tr>
                @if($invoice->returned_amount > 0)
                    <tr><td colspan="6">المرتجع (إشعارات دائنة)</td><td class="num">{{ number_format($invoice->returned_amount, 2) }} ر.س</td></tr>
                @endif
                <tr><td colspan="6">المتبقي</td><td class="num">{{ number_format($invoice->remaining(), 2) }} ر.س</td></tr>
            </tfoot>
        </table>
    </div>

    @if($invoice->notes)
        <p class="mt"><span class="muted">ملاحظات:</span> {{ $invoice->notes }}</p>
    @endif

    <div class="mt">
        @if($invoice->status === 'draft')
            <form method="POST" action="{{ route('sales.invoices.issue', $invoice) }}" style="display:inline">
                @csrf
                <button type="submit" class="btn btn-primary">إصدار الفاتورة</button>
            </form>
        @endif
        @if(in_array($invoice->status, ['issued', 'partially_paid'], true) && $invoice->remaining() > 0 && !($invoice->installmentPlan && $invoice->installmentPlan->status === 'active'))
            <a href="{{ route('sales.invoices.payments.create', $invoice) }}" class="btn btn-navy">تسجيل دفعة</a>
        @endif
        @if(in_array($invoice->status, ['issued', 'partially_paid', 'overdue'], true) && $invoice->remaining() > 0 && !($invoice->installmentPlan && $invoice->installmentPlan->status === 'active') && auth()->user()?->hasPermission('sales.manage'))
            <a href="{{ route('installments.create', ['invoice_id' => $invoice->id]) }}" class="btn">📅 إنشاء خطة تقسيط</a>
        @endif
        @if(in_array($invoice->status, ['issued', 'partially_paid', 'paid', 'overdue'], true) && auth()->user()?->hasPermission('sales.manage'))
            <a href="{{ route('sales.returns.create', ['invoice_id' => $invoice->id]) }}" class="btn">↩️ إنشاء مرتجع</a>
        @endif
        <a href="{{ route('sales.invoices') }}" class="btn">عودة للفواتير</a>
    </div>
</div>

@if($invoice->installmentPlan)
<div class="card">
    <div class="card-head">
        <div>
            <h2>خطة التقسيط {{ $invoice->installmentPlan->number }}</h2>
            <p class="sub">
                {{ $invoice->installmentPlan->installments_count }} أقساط شهرية —
                المُحصَّل {{ number_format($invoice->installmentPlan->collectedAmount(), 2) }} ر.س من
                {{ number_format($invoice->installmentPlan->total_amount, 2) }} ر.س —
                المتبقي {{ number_format($invoice->installmentPlan->remainingAmount(), 2) }} ر.س
            </p>
        </div>
        <span class="badge {{ $invoice->installmentPlan->displayStatus() === 'completed' ? 'badge-green' : ($invoice->installmentPlan->displayStatus() === 'overdue' ? 'badge-red' : 'badge-amber') }}">{{ $invoice->installmentPlan->displayStatusLabel() }}</span>
    </div>
    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr><th>القسط</th><th>تاريخ الاستحقاق</th><th>المبلغ</th><th>الحالة</th><th>تاريخ التحصيل</th></tr>
            </thead>
            <tbody>
                @foreach($invoice->installmentPlan->installments as $inst)
                    <tr class="{{ $inst->isOverdue() ? 'row-overdue' : '' }}">
                        <td class="num">{{ $inst->sequence }} / {{ $invoice->installmentPlan->installments_count }}</td>
                        <td class="num">{{ $inst->due_date->format('Y-m-d') }}</td>
                        <td class="num">{{ number_format($inst->amount, 2) }} ر.س</td>
                        <td><span class="badge {{ $inst->statusBadge() }}">{{ $inst->statusLabel() }}</span></td>
                        <td class="num">{{ $inst->paid_date?->format('Y-m-d') ?? '—' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <div class="mt">
        <a href="{{ route('installments.show', $invoice->installmentPlan) }}" class="btn btn-primary">عرض الخطة وتحصيل الأقساط</a>
    </div>
</div>
@endif

@if($invoice->returns->isNotEmpty())
<div class="card">
    <h2>المرتجعات (الإشعارات الدائنة)</h2>
    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr><th>الإشعار الدائن</th><th>التاريخ</th><th>الصافي</th><th>الضريبة</th><th>الإجمالي</th><th></th></tr>
            </thead>
            <tbody>
                @foreach($invoice->returns as $ret)
                    <tr>
                        <td><a href="{{ route('sales.returns.show', $ret) }}">{{ $ret->number }}</a></td>
                        <td class="num">{{ $ret->date->format('Y-m-d') }}</td>
                        <td class="num">{{ number_format($ret->subtotal, 2) }} ر.س</td>
                        <td class="num">{{ number_format($ret->vat_amount, 2) }} ر.س</td>
                        <td class="num">{{ number_format($ret->total, 2) }} ر.س</td>
                        <td><a href="{{ route('sales.returns.show', $ret) }}" class="btn btn-sm">عرض الإشعار</a></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
@endif

@if($invoice->payments->isNotEmpty())
<div class="card">
    <h2>الدفعات</h2>
    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr><th>التاريخ</th><th>المبلغ</th><th>الطريقة</th><th>المرجع</th></tr>
            </thead>
            <tbody>
                @foreach($invoice->payments as $payment)
                    <tr>
                        <td class="num">{{ $payment->date->format('Y-m-d') }}</td>
                        <td class="num">{{ number_format($payment->amount, 2) }} ر.س</td>
                        <td>{{ ['cash' => 'نقدي', 'bank' => 'بنكي', 'transfer' => 'تحويل', 'mada' => 'مدى'][$payment->method] ?? $payment->method }}</td>
                        <td>{{ $payment->reference ?? '—' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
@endif

@if($invoice->zatca_qr)
<div class="card">
    <h2>الفاتورة الإلكترونية (ZATCA)</h2>
    @if(View::exists('partials.zatca-qr'))
        @include('partials.zatca-qr', ['tlv' => $invoice->zatca_qr, 'qrSvg' => $qrSvg, 'total' => (float) $invoice->total, 'vatAmount' => (float) $invoice->vat_amount])
    @else
        <div class="qr-box">
            <strong>رمز QR — TLV (Base64)</strong>
            <p class="small muted">جزء ZATCA لم يُركَّب بعد؛ يُعرض نص TLV الخام إلى حين توفره.</p>
            <code>{{ $invoice->zatca_qr }}</code>
        </div>
    @endif
</div>
@endif
@endsection
