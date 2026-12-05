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

**القواعد المحاسبية المطبقة:** ضريبة القيمة المضافة 15% على كل الفواتير، العملة ريال سعودي، كل المبالغ `decimal(15,2)`، وكل قيد محاسبي متوازن (مجموع المدين = مجموع الدائن) — النظام يرفض القيد غير المتوازن.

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

ثم افتح http://localhost:8000 — ستجد بيانات تجريبية لشركة «شركة براعة للتجارة» (الرياض): 17 حسابًا، 8 منتجات، 5 عملاء، 3 موردين، 6 موظفين، فواتير وعروض ورواتب جاهزة للاستكشاف.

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

67 اختبارًا (284 تأكيدًا) — تشمل: توازن القيود اليومية، حسابات الضريبة والتقريب، رياضيات المخزون (ومنع السحب تحت الصفر)، إجماليات الفواتير، دورة المبيعات الكاملة (إصدار → قيد → خصم مخزون → QR)، دورة المشتريات، حسابات الرواتب والتأمينات، وتشفير TLV وفكّه.

## 📁 بنية المشروع

```
app/
  Http/Controllers/   # Dashboard, Accounting, Inventory, Sales, Purchases, HR, Zatca
  Models/             # Account, JournalEntry, Product, StockMovement, Customer,
                      #   Quotation, Invoice, Supplier, PurchaseOrder, SupplierBill,
                      #   Department, Employee, Attendance, Leave, Payroll
  Services/           # JournalService, VatService, StockService, InvoiceService,
                      #   PurchaseService, PayrollService, ZatcaService
database/
  migrations/         # بادئات زمنية لكل وحدة (1000 محاسبة … 1500 فوترة)
  seeders/            # بيانات تجريبية سعودية واقعية لكل وحدة
resources/views/      # واجهات Blade عربية RTL (تصميم مخصص، بدون CDN)
routes/               # ملف مستقل لكل وحدة (accounting, inventory, sales, purchases, hr, zatca)
config/erp.php        # بيانات الشركة التجريبية ونسبة الضريبة والعملة
```

## 🔧 ملاحظات تقنية

- **صرف الرواتب:** قيد الصرف هو مدين 5020 (الإجمالي + حصة صاحب العمل من التأمينات) / دائن 1010 (الصافي) / دائن 2030 (حصتا الموظف وصاحب العمل) — لأن حصة صاحب العمل مصروف إضافي، والقيد بدونها لا يتوازن.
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

Open http://localhost:8000 — seeded with demo data for «Baraa Trading Co.» (Riyadh).

### Tests

```bash
php vendor/bin/phpunit   # 67 tests, 284 assertions
```

### License

MIT — see [LICENSE](LICENSE).
