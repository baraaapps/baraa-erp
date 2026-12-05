# براعة ERP — Baraa ERP

نظام إدارة أعمال عربي مفتوح المصدر، مبني بـ Laravel — محاسبة، مخزون، مبيعات، مشتريات، موارد بشرية، وفوترة إلكترونية ZATCA — بدون أي API خارجي.

**Baraa ERP** is a free, open-source, Arabic-first business management system built with Laravel: accounting, inventory, sales, purchases, HR, and ZATCA e-invoicing — with zero external APIs.

![Laravel](https://img.shields.io/badge/Laravel-13-FF2D20) ![PHP](https://img.shields.io/badge/PHP-8.3-777BB3) ![License](https://img.shields.io/badge/License-MIT-14B8A6) ![RTL](https://img.shields.io/badge/UI-Arabic%20RTL-0F2A43)

---

## ✨ الوحدات

| الوحدة | ما فيها |
|---|---|
| 📒 **المحاسبة** | دليل حسابات سعودي (17 حسابًا)، قيود يومية مزدوجة (مدين = دائن إجباريًا)، ميزان مراجعة، قائمة دخل، ميزانية عمومية |
| 📦 **المخزون** | منتجات ومستودعات وحركات مخزون، تنبيه انخفاض المخزون، تقييم المخزون بسعر التكلفة |
| 🧾 **المبيعات** | عملاء، عروض أسعار، فواتير، تحصيلات — إصدار الفاتورة يرحّل القيود ويخصم المخزون ويولّد QR الفوترة |
| 🛒 **المشتريات** | موردون، أوامر شراء، فواتير موردين، مدفوعات — استلام الفاتورة يضيف المخزون ويرحّل القيود |
| 🧑‍💼 **الموارد البشرية** | موظفون وأقسام وحضور وإجازات ورواتب — حساب التأمينات الاجتماعية (GOSI) سعودي 10% / 12% وغير سعودي 0% / 2% |
| 🔳 **الفوترة الإلكترونية ZATCA** | توليد بيانات TLV (Base64) ورمز QR (SVG) للفاتورة المبسطة وفق متطلبات هيئة الزكاة والضريبة والجمارك |
| 👤 **المستخدمون والصلاحيات** | أدوار وصلاحيات في قاعدة البيانات (مدير/محاسب/أمين مستودع/مندوب مبيعات)، حماية كل مسارات الوحدات، وصفحة 403 عربية |
| 🕵️ **سجل التدقيق** | تدوين تلقائي لكل إنشاء/تعديل/حذف على الفواتير والقيود والمنتجات والموظفين والرواتب، مع صفحة قابلة للتصفية |
| 📊 **التقارير (v1.2)** | قائمة تدفقات نقدية (تشغيلي/استثماري/تمويلي) مطابقة مع رصيد الصندوق والبنك، وأعمار ذمم العملاء والموردين (غير مستحق، 1–30، 31–60، 61–90، +90 يومًا)، وتصدير CSV (BOM عربي لـ Excel) وطباعة لكل التقارير |
| ↩️ **المرتجعات والإشعارات (v1.3)** | مرتجعات مبيعات (إشعارات دائنة) ومشتريات (إشعارات مدينة) — إعادة/إخراج المخزون، قيود عكسية متوازنة شاملة الضريبة وعكس تكلفة البضاعة، تخفيض المتبقي وأرصدة العملاء والموردين، وحالة الإرجاع على الفاتورة |

**القواعد المحاسبية المطبقة:** ضريبة القيمة المضافة 15% على كل الفواتير، العملة ريال سعودي، كل المبالغ `decimal(15,2)`، وكل قيد محاسبي متوازن (مجموع المدين = مجموع الدائن) — النظام يرفض القيد غير المتوازن.

## 🆕 ما الجديد في v1.1 — المستخدمون والأدوار وسجل التدقيق

- **تسجيل دخول/خروج** بجلسات Laravel المدمجة (بدون أي حزمة خارجية)؛ كل المسارات محمية، والضيف يُحوَّل لصفحة الدخول.
- **4 أدوار و12 صلاحية** مخزنة في قاعدة البيانات (`roles`، `permissions`، وجدولا الربط)؛ كل وحدة لها صلاحية عرض وصلاحية إدارة، والمستخدم غير المصرّح يرى صفحة 403 عربية.
- **سجل تدقيق** (`audit_logs`) يُكتب تلقائيًا عند إنشاء/تعديل/حذف الفواتير والقيود اليومية والمنتجات والموظفين والرواتب — مع المستخدم والقيم القديمة/الجديدة وعنوان IP — وصفحة `/audit-logs` قابلة للتصفية (المستخدم، الإجراء، النموذج، التاريخ).

### 🔑 الحسابات التجريبية

| الدور | البريد الإلكتروني | كلمة المرور |
|---|---|---|
| مدير النظام (كل الصلاحيات) | admin@baraaapps.com | admin123 |
| محاسب | accountant@baraaapps.com | accountant123 |
| أمين مستودع | warehouse@baraaapps.com | warehouse123 |
| مندوب مبيعات | sales@baraaapps.com | sales123 |

> ⚠️ كلمات مرور تجريبية — **غيّرها قبل الاستخدام في الإنتاج** (وأضف مستخدمين حقيقيين واحذف الحسابات التجريبية).

## 🆕 ما الجديد في v1.2 — تقارير أعمق

- **قائمة التدفقات النقدية** (`/reports/cash-flow`): تشغيلي/استثماري/تمويلي، مشتقة من القيود اليومية على حسابي الصندوق (1010) والبنك (1020) — كل سطر نقدي يُوزَّع على الأقسام حسب الحساب المقابل في القيد نفسه؛ باختيار الشهر أو نطاق تاريخي، مع رصيد أول/آخر الفترة وشارة مطابقة مع رصيد النقدية الفعلي.
- **أعمار الذمم المدينة** (`/reports/receivables-aging`): أرصدة العملاء المفتوحة موزعة على فئات (غير مستحق، 1–30، 31–60، 61–90، أكثر من 90 يومًا) حسب تاريخ الاستحقاق، لكل عميل وللإجمالي، مع جدول تفاصيل الفواتير المفتوحة.
- **أعمار الذمم الدائنة** (`/reports/payables-aging`): نفس المنطق على فواتير الموردين.
- **تصدير وطباعة**: كل التقارير الخمسة (ميزان المراجعة، قائمة الدخل، الميزانية العمومية، التدفقات النقدية، أعمار الذمم) لها زر طباعة (CSS خاص بالطباعة يخفي القائمة الجانبية والأزرار) وتنزيل CSV بترميز UTF-8 BOM حتى تفتح العربية سليمة في Excel — بدون أي حزمة خارجية.
- **قسم «التقارير»** جديد في القائمة الجانبية يربط كل التقارير؛ كل مسارات التقارير تحت صلاحية `accounting.view` (محاسب/مدير) دون صلاحية جديدة.

## 🆕 ما الجديد في v1.3 — المرتجعات والإشعارات الدائنة/المدينة

- **مرتجع مبيعات** (`/sales/returns`): إرجاع (جزء من) فاتورة مصدرة — الكميات تعود للمخزون عبر سجلات حركة (`sales_return`)، وقيد عكسي متوازن تلقائيًا (مدين إيرادات المبيعات 4010 + الضريبة المستحقة 2020 / دائن العملاء 1030) مع عكس تكلفة البضاعة (مدين المخزون 1040 / دائن 5010)، ويُخفَّض المتبقي على الفاتورة ورصيد العميل وأعمار الذمم.
- **مرتجع مشتريات** (`/purchases/returns`): إرجاع بضاعة لمورد — إخراج من المخزون (`purchase_return`)، وقيد عكسي (مدين الموردون 2010 / دائن المخزون 1040 + الضريبة المدخلة 1060)، ويُخفَّض المتبقي على فاتورة المورد ورصيد المورد.
- **إشعارات دائنة/مدينة قابلة للطباعة**: مستند المرتجع نفسه هو الإشعار (أرقام `SR-YYYY-NNNN` و`PR-YYYY-NNNN`) — مرتبط بالفاتورة الأصلية، بسطوره وضريبة 15% وإجمالياته، مع زر طباعة.
- **حماية من الإرجاع الزائد**: إرجاع كمية أكبر من المُفوترة (أو من المتبقي بعد مرتجعات سابقة) يُرفض؛ والفاتورة المسودة لا تُرتجع.
- **حالة الإرجاع على الفاتورة**: صفحة الفاتورة/فاتورة المورد تعرض شارة «مرتجعة جزئياً/بالكامل» والمبلغ المرتجع وقائمة المرتجعات.
- لا صلاحية جديدة: مرتجعات المبيعات تحت `sales.view`/`sales.manage` ومرتجعات المشتريات تحت `purchases.view`/`purchases.manage`.

## 🖥️ لوحة التحكم

مؤشرات حية: إيرادات ومصروفات الشهر، قيمة المخزون، مستحقات العملاء والموردين، منتجات منخفضة المخزون، أحدث الفواتير، ورسم بياني لإيرادات آخر 6 أشهر.

## 🚀 التشغيل

### المتطلبات

- PHP 8.3+ مع الإضافات: `bcmath`, `ctype`, `curl`, `dom`, `fileinfo`, `gd`, `intl`, `mbstring`, `openssl`, `pdo_sqlite` (أو `pdo_mysql`), `tokenizer`, `xml`, `xmlwriter`, `zip`
- Composer 2
- SQLite (للتجربة) أو MySQL (للإنتاج)

### التثبيت

```bash
git clone https://github.com/baraaapps/baraa-erp.git
cd baraa-erp
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate:fresh --seed
php artisan serve
```

ثم افتح http://localhost:8000 — ستُحوَّل لصفحة الدخول؛ سجّل بأحد الحسابات التجريبية (مثلًا `admin@baraaapps.com` / `admin123`). ستجد بيانات تجريبية لشركة «شركة براعة للتجارة» (الرياض): 17 حسابًا، 8 منتجات، 5 عملاء، 3 موردين، 6 موظفين، فواتير وعروض ورواتب جاهزة للاستكشاف.

### الإنتاج (MySQL)

في ملف `.env` غيّر:

```
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=baraa_erp
DB_USERNAME=...
DB_PASSWORD=...
```

ثم `php artisan migrate:fresh --seed`.

## 🧪 الاختبارات

```bash
php vendor/bin/phpunit
```

109 اختبارًا (486 تأكيدًا) — تشمل: توازن القيود اليومية، حسابات الضريبة والتقريب، رياضيات المخزون (ومنع السحب تحت الصفر)، إجماليات الفواتير، دورة المبيعات الكاملة (إصدار → قيد → خصم مخزون → QR)، دورة المشتريات، حسابات الرواتب والتأمينات، وتشفير TLV وفكّه، **ومصفوفة صلاحيات الأدوار (كل دور يصل لمساراته فقط)، وكتابة سجل التدقيق عند الإنشاء/التعديل/الحذف، وتسجيل الدخول بالحسابات التجريبية، ومطابقة التدفقات النقدية مع رصيد النقدية، وتصنيف أعمار الذمم في الفئات الصحيحة، ومحتوى ملفات CSV المصدَّرة**.

## 📁 بنية المشروع

```
app/
  Http/Controllers/   # Dashboard, Accounting, Inventory, Sales, Purchases, HR, Zatca, Auth, Audit, Reports
  Http/Middleware/    # EnsurePermission (صلاحية `permission:<name>` على المسارات)
  Models/             # Account, JournalEntry, Product, StockMovement, Customer,
                      #   Quotation, Invoice, Supplier, PurchaseOrder, SupplierBill,
                      #   Department, Employee, Attendance, Leave, Payroll,
                      #   User, Role, Permission, AuditLog (+ Trait ‏Auditable)
  Services/           # JournalService, VatService, StockService, InvoiceService,
                      #   PurchaseService, PayrollService, ZatcaService, ReportService
database/
  migrations/         # بادئات زمنية لكل وحدة (1000 محاسبة … 1500 فوترة، 1600 أدوار وتدقيق)
  seeders/            # بيانات تجريبية سعودية واقعية لكل وحدة (+ RolesPermissionsSeeder)
resources/views/      # واجهات Blade عربية RTL (تصميم مخصص، بدون CDN) (+ auth/login, audit/index, errors/403, reports/cash_flow, reports/receivables_aging, reports/payables_aging)
routes/               # ملف مستقل لكل وحدة (accounting, inventory, sales, purchases, hr, zatca, auth, audit, reports)
config/erp.php        # بيانات الشركة التجريبية ونسبة الضريبة والعملة
```

## 🔧 ملاحظات تقنية

- **صرف الرواتب:** قيد الصرف هو مدين 5020 (الإجمالي + حصة صاحب العمل من التأمينات) / دائن 1010 (الصافي) / دائن 2030 (حصتا الموظف وصاحب العمل) — لأن حصة صاحب العمل مصروف إضافي، والقيد بدونها لا يتوازن.
- **الأدوار والصلاحيات:** لا حزم خارجية — جداول `roles` و`permissions` و`permission_role` و`role_user`، و`User::hasPermission()` (المدير يملك كل شيء). مصفوفة الأدوار: مدير (الكل)؛ محاسب (عرض المحاسبة/المبيعات/المشتريات/الموارد البشرية/ZATCA + سجل التدقيق)؛ أمين مستودع (عرض وإدارة المخزون فقط)؛ مندوب مبيعات (عرض وإدارة المبيعات + عرض المخزون وZATCA). مسارات الإضافة/التعديل محمية بصلاحيات `*.manage` المنفصلة عن صلاحيات العرض `*.view`.
- **التقارير (v1.2):** قائمة التدفقات النقدية تُشتق من القيود على 1010/1020 فقط؛ تصنيف الحساب المقابل: 1050 → استثماري، 3010/3020 → تمويلي، وكل ما عداه → تشغيلي. التوزيع تناسبي مع مبالغ الحسابات غير النقدية في القيد نفسه. أعمار الذمم تُحسب من `remaining()` للفواتير/فواتير الموردين الصادرة غير المسددة بالكامل؛ بدون تاريخ استحقاق يُستخدم تاريخ المستند. CSV يُبنى بـ `fputcsv` مع BOM يدويًا (`\xEF\xBB\xBF`) — لا حزمة خارجية. ملاحظة تقنية: خادم التطوير المدمج في PHP (`php -S` بدون سكربت توجيه) يعيد 404 للروابط المنتهية بـ `.csv` قبل وصولها إلى Laravel؛ للتحقق الحي استُخدم سكربت توجيه صغير في `/tmp` يحوّل كل ما ليس ملفًا ثابتًا إلى `public/index.php` (ليس جزءًا من المشروع).
- **رمز QR:** يُولَّد بصيغة SVG عبر `simplesoftwareio/simple-qrcode`؛ إن لم تتوفر إضافة `libxml`/`dom` في PHP يعرض النظام نص TLV (Base64) بدلًا منه.
- **بدون أي API خارجي:** كل شيء يعمل بكود النظام وقاعدة بياناته فقط.

## 📄 الرخصة

MIT — استخدمه وعدّله وشاركه بحرية، مع الإبقاء على إشعار الرخصة.

---

## English

**Baraa ERP** — a free, open-source, Arabic-first ERP built with Laravel 13 / PHP 8.3.

- **Accounting:** Saudi chart of accounts, enforced double-entry journals, trial balance, P&L, balance sheet.
- **Inventory:** products, warehouses, stock movements, low-stock alerts, stock valuation.
- **Sales:** customers, quotations, invoices, payments — issuing an invoice posts journals, decrements stock, and generates the ZATCA QR.
- **Purchases:** suppliers, purchase orders, supplier bills, payments — receiving a bill adds stock and posts journals.
- **HR:** employees, departments, attendance, leaves, payroll with GOSI (Saudi 10% employee / 12% employer; non-Saudi 0% / 2%).
- **ZATCA e-invoicing:** TLV (Base64) + QR (SVG) generation for simplified invoices, per ZATCA rules.
- **Users, roles & audit (v1.1):** session login, 4 roles / 12 DB permissions guarding every module route (Arabic 403 page), automatic audit log for invoices, journal entries, products, employees and payrolls, with a filterable `/audit-logs` page.
- **Deeper reports (v1.2):** cash flow statement (operating/investing/financing) derived from journal entries on cash/bank accounts and reconciled to their balances, AR & AP aging (current, 1–30, 31–60, 61–90, 90+ days), and CSV export (UTF-8 BOM for Excel Arabic) + print view for all five main reports.
- **Rules:** 15% VAT, SAR currency, every journal balanced (debit = credit) or rejected, zero external APIs.

### Quick start

```bash
git clone https://github.com/baraaapps/baraa-erp.git
cd baraa-erp
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate:fresh --seed
php artisan serve
```

Open http://localhost:8000 — you'll be redirected to the login page; sign in with a demo account (e.g. `admin@baraaapps.com` / `admin123`). Seeded with demo data for «Baraa Trading Co.» (Riyadh).

### Tests

```bash
php vendor/bin/phpunit   # 109 tests, 486 assertions
```

### License

MIT — see [LICENSE](LICENSE).
