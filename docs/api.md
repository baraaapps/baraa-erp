# توثيق واجهة برمجة التطبيقات — Baraa ERP REST API v1

> النسخة التفاعلية من هذا التوثيق داخل التطبيق: `/api-docs` (بعد تسجيل الدخول).
> كل الأمثلة أدناه حقيقية من البيانات المزروعة (`migrate:fresh --seed`) ومن
> تجربة حية على الخادم المحلي.

## الأساسيات

- **البادئة:** `/api/v1` — كل المسارات تعيد JSON فقط.
- **المصادقة:** رمز شخصي في الترويسة `Authorization: Bearer <token>`.
  الرمز ينتمي لمستخدم ويرث صلاحياته بالضبط (نموذج الأدوار والصلاحيات v1.1).
- **إدارة الرموز:** من الويب `/api-tokens` (إنشاء / إلغاء / آخر استخدام).
- **حد الطلبات:** 60 طلبًا في الدقيقة **لكل رمز**؛ عند التجاوز `429` مع
  الترويسة `Retry-After` (بالثواني). كل استجابة تحمل
  `X-RateLimit-Limit` و`X-RateLimit-Remaining`.

### رمز تجريبي (لحساب المدير — ألغه قبل أي استخدام حقيقي)

```
baraa-demo-token-20261205-00000000000001
```

### مثال سريع

```bash
curl http://localhost:8000/api/v1/customers \
  -H "Authorization: Bearer baraa-demo-token-20261205-00000000000001"
```

## صيغة الاستجابة

```json
// نجاح
{"success": true, "data": {...}}

// قائمة (ترقيم صفحات)
{"success": true, "data": [...],
 "meta": {"current_page": 1, "per_page": 15, "total": 42, "last_page": 3}}

// خطأ
{"success": false,
 "error": {"code": "unauthenticated",
           "message": "رمز API غير صالح أو ملغى أو منتهٍ.",
           "message_en": "Invalid, revoked or expired API token."}}
```

| رمز HTTP | `error.code` | المعنى |
|---|---|---|
| 401 | `unauthenticated` | لا يوجد رمز، أو الرمز غير صالح / ملغى / منتهٍ |
| 403 | — | الرمز صالح لكن صاحبه لا يملك الصلاحية المطلوبة |
| 404 | — | السجل غير موجود |
| 422 | `validation_error` | حقول غير صالحة — `errors` (عربي) و`errors_en` (إنجليزي) لكل حقل |
| 422 | `invalid_state` | العملية غير ممكنة في حالة السجل الحالية (مثال: إصدار فاتورة مصدرة) |
| 422 | `invalid_payment` | الدفعة غير صالحة (مثال: مبلغ أكبر من المتبقي) |
| 422 | `has_active_installment_plan` | الفاتورة لها خطة تقسيط نشطة — التحصيل عبر الأقساط فقط |
| 429 | `rate_limited` | تجاوز حد 60 طلبًا/دقيقة للرمز — `retry_after_seconds` |

**الترقيم:** معاملا `per_page` (افتراضي 15، أقصى 100) و`page`.

## المسارات

### العملاء — القراءة `sales.view` / الكتابة `sales.manage`

| المسار | الوصف |
|---|---|
| `GET /api/v1/customers` | قائمة — تصفية بـ `q` (اسم/جوال/بريد) و`is_active` |
| `GET /api/v1/customers/{id}` | عميل واحد (مع رصيده وعدد فواتيره) |
| `POST /api/v1/customers` | إنشاء عميل |
| `PUT /api/v1/customers/{id}` | تعديل عميل (PATCH أيضًا) |

مثال — إنشاء عميل:

```bash
curl -X POST http://localhost:8000/api/v1/customers \
  -H "Authorization: Bearer TOKEN" -H "Content-Type: application/json" \
  -d '{"name": "شركة المثال للتجارة", "phone": "0111111111",
       "email": "info@example.com", "city": "الرياض"}'
```

مثال — استجابة عميل موجود (شركة النور للتجارة):

```json
{"success": true, "data": {
  "id": 1, "name": "شركة النور للتجارة", "phone": "0112345678",
  "email": "info@alnoor.com", "city": "الرياض",
  "vat_number": "300000000000011", "price_list_id": 1,
  "price_list_name": "أسعار الجملة", "is_active": true,
  "balance": 0, "invoices_count": 1}}
```

### المنتجات والمخزون — `inventory.view` (قراءة فقط)

| المسار | الوصف |
|---|---|
| `GET /api/v1/products` | قائمة — تصفية بـ `q` و`category` و`is_active` و`low_stock=1` |
| `GET /api/v1/products/{id}` | منتج واحد مع مخزونه الإجمالي ولكل مستودع |
| `GET /api/v1/stock` | مستويات المخزون الحالية (منتج × مستودع) — تصفية بـ `product_id` و`warehouse_id` |
| `GET /api/v1/stock/movements` | حركات المخزون — تصفية بـ `product_id` و`warehouse_id` و`type=in\|out` و`date_from/date_to` |

مثال — استجابة منتج موجود (ماوس لاسلكي، بعد التزرعة وقبل أي بيع):

```json
{"success": true, "data": {
  "id": 7, "sku": "PRD-007", "barcode": "622000100007",
  "name": "ماوس لاسلكي", "unit": "قطعة",
  "cost_price": 45, "sale_price": 79, "vat_rate": 15,
  "reorder_level": 5, "is_active": true,
  "stock_total": 35, "is_low_stock": false,
  "stock_by_warehouse": [
    {"warehouse_id": 1, "warehouse_name": "المستودع الرئيسي — الرياض", "quantity": 35},
    {"warehouse_id": 2, "warehouse_name": "مستودع جدة", "quantity": 0}
  ]}}
```

### الفواتير — القراءة `sales.view` / الكتابة `sales.manage`

| المسار | الوصف |
|---|---|
| `GET /api/v1/invoices` | قائمة — تصفية بـ `customer_id` و`status` و`source` و`date_from/date_to` |
| `GET /api/v1/invoices/{id}` | فاتورة واحدة مع سطورها ودفعاتها |
| `POST /api/v1/invoices` | إنشاء فاتورة مسودة |
| `POST /api/v1/invoices/{id}/issue` | إصدار الفاتورة (قيود + مخزون + ZATCA QR) |
| `POST /api/v1/invoices/{id}/payments` | تسجيل دفعة |

**إنشاء الفاتورة** يمرّ بنفس خط أنابيب الويب حرفيًا: السطور تُحلّ أسعارها
وخصوماتها عبر `PricingService` (سعر قائمة العميل + أفضل خصم منطبق)، ثم
`InvoiceService::totals()`، ثم إنشاء المسودة. سعر الوحدة الفارغ = سعر
قائمة العميل أو سعر البيع؛ والخصم اليدوي `discount_percent` ينافس
القواعد التلقائية بقاعدة الخصم الواحد (v1.7).

مثال — إنشاء فاتورة لشركة النور (قائمة جملة: الماوس 65 ر.س + عرض ديسمبر 10%):

```bash
curl -X POST http://localhost:8000/api/v1/invoices \
  -H "Authorization: Bearer TOKEN" -H "Content-Type: application/json" \
  -d '{"customer_id": 1, "date": "2026-12-05",
       "lines": [{"product_id": 7, "description": "ماوس لاسلكي", "quantity": 2}]}'
```

الاستجابة الحية (INV-2026-0006):

```json
{"success": true, "data": {
  "id": 6, "number": "INV-2026-0006",
  "customer_name": "شركة النور للتجارة", "date": "2026-12-05",
  "subtotal": 130, "discount_amount": 13, "vat_amount": 17.55,
  "total": 134.55, "paid_amount": 0, "remaining": 134.55,
  "status": "draft", "source": "regular", "has_zatca_qr": false,
  "lines": [{"product_id": 7, "product_name": "ماوس لاسلكي",
             "quantity": 2, "unit_price": 65, "vat_rate": 15,
             "discount_percent": 10, "discount_amount": 13,
             "line_total": 117}]}}
```

مثال — إصدار الفاتورة ثم تسجيل دفعة كاملة (نفس المثال الحي):

```bash
curl -X POST http://localhost:8000/api/v1/invoices/6/issue \
  -H "Authorization: Bearer TOKEN"
# => {"success": true, "data": {"status": "issued", "has_zatca_qr": true, ...}}

curl -X POST http://localhost:8000/api/v1/invoices/6/payments \
  -H "Authorization: Bearer TOKEN" -H "Content-Type: application/json" \
  -d '{"amount": 134.55, "method": "cash", "reference": "سند قبض تجريبي API"}'
# => {"success": true, "data": {
#      "invoice": {"status": "paid", "paid_amount": 134.55, "remaining": 0},
#      "payment": {"amount": 134.55, "method": "cash"}}}
```

الإصدار يرحّل عبر `InvoiceService::issue()` قيد المبيعات (مدين 1030
134.55 / دائن 4010 117 / دائن 2020 17.55) + قيد تكلفة البضاعة (مدين
5010 90 / دائن 1040 90) ويخصم المخزون (35 ← 33) ويولّد ZATCA QR؛
والدفعة ترحّل عبر `InvoiceService::recordPayment()` (مدين 1010 /
دائن 1030). بلا منطق محاسبي مكرر — الويب والـ API لا يفترقان.

### الموظفون — `hr.view` (قراءة فقط)

| المسار | الوصف |
|---|---|
| `GET /api/v1/employees` | قائمة — تصفية بـ `q` و`department_id` و`nationality=saudi\|non_saudi` و`is_active` |
| `GET /api/v1/employees/{id}` | موظف واحد (مع رصيد السلف المستحق) |

مثال — موظف موجود (أحمد محمد العتيبي):

```json
{"success": true, "data": {
  "id": 1, "employee_no": "EMP-001", "name": "أحمد محمد العتيبي",
  "nationality": "saudi", "nationality_label": "سعودي",
  "department_name": "المبيعات", "job_title": "مدير المبيعات",
  "basic_salary": 9000, "allowances": 1500, "gross_salary": 10500,
  "hire_date": "2025-01-01", "is_active": true, "payrolls_count": 1,
  "outstanding_advance_balance": 6000}}
```

## ملاحظات

- كل عمليات الكتابة في الـ API تستدعي طبقة الخدمات نفسها التي يستخدمها
  الويب (`InvoiceService`، `StockService`، `PricingService`،
  `JournalService`) — فلا يمكن أن يفترق سلوك الويب والـ API.
- إنشاء الفواتير عبر الـ API يُسجَّل في سجل التدقيق مثل الويب
  (نموذج `Invoice` يحمل صفة `Auditable`).
- الرمز يُخزَّن هاش sha256 فقط؛ النص الكامل يُعرض لصاحبه مرة واحدة عند
  الإنشاء ثم لا يمكن استرجاعه — أنشئ رمزًا جديدًا بدلًا منه عند فقده.
- لا حزمة Sanctum في المشروع — نظام الرموز مبني بكود التطبيق نفسه
  (`App\Models\ApiToken` + `App\Http\Middleware\AuthenticateApiToken`).
