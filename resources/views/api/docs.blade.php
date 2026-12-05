@extends('layouts.app')

@section('title', 'توثيق API')

@section('content')
<div class="card">
    <h2>📖 توثيق واجهة برمجة التطبيقات (REST API v1)</h2>
    <p class="muted">كل المسارات تحت البادئة <code dir="ltr">/api/v1</code> وتعيد JSON فقط. المصادقة برمز شخصي يرث صلاحيات صاحبه — نفس نموذج الأدوار والصلاحيات (v1.1) المطبَّق على الويب.</p>

    <h3>المصادقة</h3>
    <p>أنشئ رمزًا من صفحة <a href="{{ route('api.tokens') }}">رموز API</a>، ثم أرسله في الترويسة:</p>
    <pre class="api-code">Authorization: Bearer &lt;token&gt;</pre>
    <p>رمز تجريبي (لحساب المدير — ألغه قبل أي استخدام حقيقي):</p>
    <pre class="api-code">{{ $demoToken }}</pre>
    <p>مثال سريع:</p>
    <pre class="api-code">curl {{ $baseUrl }}/api/v1/customers \
  -H "Authorization: Bearer {{ $demoToken }}"</pre>

    <h3>حد الطلبات</h3>
    <p>60 طلبًا في الدقيقة لكل رمز. عند التجاوز يُرجع الخادم <code dir="ltr">429</code> مع الترويسة <code dir="ltr">Retry-After</code> (بالثواني). كل استجابة ناجحة تحمل <code dir="ltr">X-RateLimit-Limit</code> و<code dir="ltr">X-RateLimit-Remaining</code>.</p>

    <h3>صيغة الاستجابة</h3>
    <pre class="api-code">// نجاح
{"success": true, "data": {...}}

// قائمة (ترقيم صفحات)
{"success": true, "data": [...],
 "meta": {"current_page": 1, "per_page": 15, "total": 42, "last_page": 3}}

// خطأ
{"success": false,
 "error": {"code": "unauthenticated",
           "message": "رمز API غير صالح أو ملغى أو منتهٍ.",
           "message_en": "Invalid, revoked or expired API token."}}</pre>
    <p>رموز الأخطاء: <code dir="ltr">unauthenticated</code> (401) — <code dir="ltr">forbidden</code> (403، لا تملك الصلاحية) — <code dir="ltr">not_found</code> (404) — <code dir="ltr">validation_error</code> (422، مع <code dir="ltr">errors</code> بالعربية و<code dir="ltr">errors_en</code> بالإنجليزية لكل حقل) — <code dir="ltr">invalid_state</code> / <code dir="ltr">invalid_payment</code> / <code dir="ltr">has_active_installment_plan</code> (422) — <code dir="ltr">rate_limited</code> (429).</p>
    <p>الترقيم: معامل <code dir="ltr">per_page</code> (افتراضي 15، أقصى 100) و<code dir="ltr">page</code>.</p>
</div>

<div class="card">
    <h3>العملاء <span class="badge badge-green">sales.view</span> <span class="badge badge-amber">الكتابة: sales.manage</span></h3>
    <div class="table-wrap">
        <table class="table">
            <thead><tr><th>المسار</th><th>الوصف</th></tr></thead>
            <tbody>
                <tr><td dir="ltr">GET /api/v1/customers</td><td>قائمة العملاء — تصفية بـ <code dir="ltr">q</code> (اسم/جوال/بريد) و<code dir="ltr">is_active</code></td></tr>
                <tr><td dir="ltr">GET /api/v1/customers/{id}</td><td>عميل واحد (مع رصيده وعدد فواتيره)</td></tr>
                <tr><td dir="ltr">POST /api/v1/customers</td><td>إنشاء عميل</td></tr>
                <tr><td dir="ltr">PUT /api/v1/customers/{id}</td><td>تعديل عميل</td></tr>
            </tbody>
        </table>
    </div>
    <p>مثال — إنشاء عميل:</p>
    <pre class="api-code">curl -X POST {{ $baseUrl }}/api/v1/customers \
  -H "Authorization: Bearer {{ $demoToken }}" \
  -H "Content-Type: application/json" \
  -d '{"name": "شركة المثال للتجارة", "phone": "0111111111",
       "email": "info@example.com", "city": "الرياض"}'</pre>
    <p>مثال — استجابة عميل موجود:</p>
    <pre class="api-code">{"success": true, "data": {
  "id": {{ $customer?->id }}, "name": "{{ $customer?->name }}",
  "phone": "{{ $customer?->phone }}", "email": "{{ $customer?->email }}",
  "city": "{{ $customer?->city }}", "vat_number": "{{ $customer?->vat_number }}",
  "is_active": true, "balance": {{ $customer ? round($customer->balance(), 2) : 0 }},
  "invoices_count": {{ $customer?->invoices()->count() ?? 0 }}}}</pre>
</div>

<div class="card">
    <h3>المنتجات والمخزون <span class="badge badge-green">inventory.view</span></h3>
    <div class="table-wrap">
        <table class="table">
            <thead><tr><th>المسار</th><th>الوصف</th></tr></thead>
            <tbody>
                <tr><td dir="ltr">GET /api/v1/products</td><td>قائمة المنتجات — تصفية بـ <code dir="ltr">q</code> و<code dir="ltr">category</code> و<code dir="ltr">is_active</code> و<code dir="ltr">low_stock=1</code></td></tr>
                <tr><td dir="ltr">GET /api/v1/products/{id}</td><td>منتج واحد مع مخزونه الإجمالي ولكل مستودع</td></tr>
                <tr><td dir="ltr">GET /api/v1/stock</td><td>مستويات المخزون الحالية (منتج × مستودع) — تصفية بـ <code dir="ltr">product_id</code> و<code dir="ltr">warehouse_id</code></td></tr>
                <tr><td dir="ltr">GET /api/v1/stock/movements</td><td>حركات المخزون — تصفية بـ <code dir="ltr">product_id</code> و<code dir="ltr">warehouse_id</code> و<code dir="ltr">type=in|out</code> و<code dir="ltr">date_from/date_to</code></td></tr>
            </tbody>
        </table>
    </div>
    <p>مثال — استجابة منتج موجود:</p>
    <pre class="api-code">{"success": true, "data": {
  "id": {{ $product?->id }}, "sku": "{{ $product?->sku }}",
  "name": "{{ $product?->name }}",
  "sale_price": {{ $product ? (float) $product->sale_price : 0 }},
  "vat_rate": {{ $product ? (float) $product->vat_rate : 15 }},
  "stock_total": {{ $product ? $product->currentStock() : 0 }},
  "is_low_stock": false,
  "stock_by_warehouse": [
    {"warehouse_id": 1, "warehouse_name": "المستودع الرئيسي — الرياض",
     "quantity": {{ $product ? $product->currentStock(1) : 0 }}}
  ]}}</pre>
</div>

<div class="card">
    <h3>الفواتير <span class="badge badge-green">sales.view</span> <span class="badge badge-amber">الكتابة: sales.manage</span></h3>
    <div class="table-wrap">
        <table class="table">
            <thead><tr><th>المسار</th><th>الوصف</th></tr></thead>
            <tbody>
                <tr><td dir="ltr">GET /api/v1/invoices</td><td>قائمة الفواتير — تصفية بـ <code dir="ltr">customer_id</code> و<code dir="ltr">status</code> و<code dir="ltr">source</code> و<code dir="ltr">date_from/date_to</code></td></tr>
                <tr><td dir="ltr">GET /api/v1/invoices/{id}</td><td>فاتورة واحدة مع سطورها ودفعاتها</td></tr>
                <tr><td dir="ltr">POST /api/v1/invoices</td><td>إنشاء فاتورة مسودة — السطور تُحلّ أسعارها وخصوماتها (قائمة أسعار العميل + أفضل خصم) مثل نموذج الويب تمامًا</td></tr>
                <tr><td dir="ltr">POST /api/v1/invoices/{id}/issue</td><td>إصدار الفاتورة — قيد مبيعات + قيد تكلفة بضاعة + خصم مخزون + ZATCA QR (عبر <code dir="ltr">InvoiceService::issue()</code>)</td></tr>
                <tr><td dir="ltr">POST /api/v1/invoices/{id}/payments</td><td>تسجيل دفعة — قيد متوازن عبر <code dir="ltr">InvoiceService::recordPayment()</code> (مرفوضة إن تجاوزت المتبقي أو كانت للفاتورة خطة تقسيط نشطة)</td></tr>
            </tbody>
        </table>
    </div>
    <p>مثال — إنشاء فاتورة (سعر الوحدة فارغ = سعر قائمة العميل أو سعر البيع):</p>
    <pre class="api-code">curl -X POST {{ $baseUrl }}/api/v1/invoices \
  -H "Authorization: Bearer {{ $demoToken }}" \
  -H "Content-Type: application/json" \
  -d '{"customer_id": {{ $customer?->id }}, "date": "2026-12-05",
       "lines": [{"product_id": {{ $product?->id }},
                  "description": "{{ $product?->name }}",
                  "quantity": 2, "discount_percent": 10}]}'</pre>
    <p>مثال — استجابة فاتورة موجودة:</p>
    <pre class="api-code">{"success": true, "data": {
  "id": {{ $invoice?->id }}, "number": "{{ $invoice?->number }}",
  "customer_name": "{{ $invoice?->customer?->name }}",
  "date": "{{ $invoice?->date?->format('Y-m-d') }}",
  "subtotal": {{ $invoice ? (float) $invoice->subtotal : 0 }},
  "discount_amount": {{ $invoice ? (float) $invoice->discount_amount : 0 }},
  "vat_amount": {{ $invoice ? (float) $invoice->vat_amount : 0 }},
  "total": {{ $invoice ? (float) $invoice->total : 0 }},
  "paid_amount": {{ $invoice ? (float) $invoice->paid_amount : 0 }},
  "remaining": {{ $invoice ? round($invoice->remaining(), 2) : 0 }},
  "status": "{{ $invoice?->status }}", "has_zatca_qr": {{ $invoice?->zatca_qr ? 'true' : 'false' }}}}</pre>
    <p>مثال — تسجيل دفعة:</p>
    <pre class="api-code">curl -X POST {{ $baseUrl }}/api/v1/invoices/{{ $invoice?->id }}/payments \
  -H "Authorization: Bearer {{ $demoToken }}" \
  -H "Content-Type: application/json" \
  -d '{"amount": 1000, "method": "cash", "reference": "سند قبض 12"}'</pre>
</div>

<div class="card">
    <h3>الموظفون <span class="badge badge-green">hr.view</span></h3>
    <div class="table-wrap">
        <table class="table">
            <thead><tr><th>المسار</th><th>الوصف</th></tr></thead>
            <tbody>
                <tr><td dir="ltr">GET /api/v1/employees</td><td>قائمة الموظفين — تصفية بـ <code dir="ltr">q</code> و<code dir="ltr">department_id</code> و<code dir="ltr">nationality=saudi|non_saudi</code> و<code dir="ltr">is_active</code></td></tr>
                <tr><td dir="ltr">GET /api/v1/employees/{id}</td><td>موظف واحد (مع رصيد السلف المستحق)</td></tr>
            </tbody>
        </table>
    </div>
</div>

<div class="card">
    <h3>ملاحظات</h3>
    <ul>
        <li>كل عمليات الكتابة في الـ API تستدعي طبقة الخدمات نفسها التي يستخدمها الويب (<code dir="ltr">InvoiceService</code>، <code dir="ltr">StockService</code>، <code dir="ltr">PricingService</code>، <code dir="ltr">JournalService</code>) — فلا يمكن أن يفترق سلوك الويب والـ API.</li>
        <li>إنشاء الفواتير عبر الـ API يُسجَّل في سجل التدقيق مثل الويب (نموذج <code dir="ltr">Invoice</code> يحمل صفة <code dir="ltr">Auditable</code>).</li>
        <li>الأخطاء 404 للسجلات غير الموجودة و403 لنقص الصلاحية تُرجع الغلاف نفسه.</li>
        <li>التوثيق الكامل في ملف <code dir="ltr">docs/api.md</code> داخل المشروع.</li>
    </ul>
</div>
@endsection
