<?php

namespace Database\Seeders;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\Quotation;
use App\Services\InvoiceService;
use Illuminate\Database\Seeder;

/**
 * بذرة المبيعات: 5 عملاء، 3 عروض أسعار (واحد مقبول)، 4 فواتير
 * (اثنتان مصدرتان ومدفوعتان بالكامل، واحدة مصدرة ومدفوعة جزئياً، واحدة مسودة).
 *
 * تُنشأ الفواتير وتُصدر وتُدفع عبر InvoiceService حتى تبقى القيود
 * والمخزون متسقة. تُزرع بعد AccountingSeeder و InventorySeeder.
 */
class SalesSeeder extends Seeder
{
    public function run(): void
    {
        $service = app(InvoiceService::class);

        // ---------- العملاء ----------
        $customers = [];
        foreach ([
            ['name' => 'شركة النور للتجارة', 'phone' => '0112345678', 'email' => 'info@alnoor.com', 'city' => 'الرياض', 'vat_number' => '300000000000011'],
            ['name' => 'مؤسسة الأفق', 'phone' => '0123456789', 'email' => 'info@alofuq.com', 'city' => 'جدة', 'vat_number' => '300000000000022'],
            ['name' => 'شركة صفا', 'phone' => '0125556677', 'email' => 'info@safa.com', 'city' => 'مكة', 'vat_number' => '300000000000033'],
            ['name' => 'متجر التقنية', 'phone' => '0134445566', 'email' => 'info@techstore.com', 'city' => 'الدمام', 'vat_number' => '300000000000044'],
            ['name' => 'شركة الوادي', 'phone' => '0143334455', 'email' => 'info@alwadi.com', 'city' => 'المدينة', 'vat_number' => '300000000000055'],
        ] as $data) {
            $customers[$data['name']] = Customer::firstOrCreate(['name' => $data['name']], $data);
        }

        // ---------- عروض الأسعار ----------
        $quotationAccepted = $this->makeQuotation($service, $customers['شركة النور للتجارة'], '2026-12-01', '2026-12-31', [
            ['name' => 'لابتوب HP 250', 'quantity' => 2],
            ['name' => 'ماوس لاسلكي', 'quantity' => 5],
        ], 'عرض توريد أجهزة لفرع الشركة الجديد.');
        $quotationAccepted->status = 'accepted';
        $quotationAccepted->save();

        $this->makeQuotation($service, $customers['مؤسسة الأفق'], '2026-12-02', '2027-01-01', [
            ['name' => 'شاشة سامسونج 24', 'quantity' => 3],
            ['name' => 'لوحة مفاتيح', 'quantity' => 4],
        ]);

        $sent = $this->makeQuotation($service, $customers['شركة صفا'], '2026-12-03', '2027-01-02', [
            ['name' => 'طابعة HP LaserJet', 'quantity' => 1],
            ['name' => 'كرسي مكتب', 'quantity' => 2],
        ]);
        $sent->status = 'sent';
        $sent->save();

        // ---------- الفواتير ----------
        // 1) من عرض السعر المقبول → مصدرة ومدفوعة بالكامل
        $invoice1 = $service->createFromQuotation($quotationAccepted);
        $invoice1->date = '2026-12-02';
        $invoice1->due_date = '2027-01-01';
        $invoice1->save();
        $service->issue($invoice1);
        $service->recordPayment($invoice1->fresh(), (float) $invoice1->total, 'bank', 'تحويل بنكي — دفعة كاملة');

        // 2) مباشرة → مصدرة ومدفوعة بالكامل
        $invoice2 = $this->makeInvoice($service, $customers['مؤسسة الأفق'], '2026-12-03', '2027-01-02', [
            ['name' => 'شاشة سامسونج 24', 'quantity' => 2],
            ['name' => 'ماوس لاسلكي', 'quantity' => 10],
        ]);
        $service->issue($invoice2);
        $service->recordPayment($invoice2->fresh(), (float) $invoice2->total, 'cash');

        // 3) مباشرة → مصدرة ومدفوعة جزئياً (1500 من 3162.50)
        $invoice3 = $this->makeInvoice($service, $customers['شركة صفا'], '2026-12-04', '2027-01-03', [
            ['name' => 'طابعة HP LaserJet', 'quantity' => 1],
            ['name' => 'كرسي مكتب', 'quantity' => 4],
        ]);
        $service->issue($invoice3);
        $service->recordPayment($invoice3->fresh(), 1500.00, 'transfer', 'دفعة أولى');

        // 4) مسودة (لا إصدار ولا دفع)
        $this->makeInvoice($service, $customers['شركة الوادي'], '2026-12-05', '2027-01-04', [
            ['name' => 'مكيف سبيلت 18000', 'quantity' => 1],
            ['name' => 'ثلاجة صغيرة', 'quantity' => 1],
        ]);
    }

    /** إنشاء عرض سعر بسطور منتجات (بالاسم) وحساب إجمالياته. */
    protected function makeQuotation(InvoiceService $service, Customer $customer, string $date, string $validUntil, array $items, ?string $notes = null): Quotation
    {
        $lines = $this->resolveItems($items);
        $totals = $service->totals($lines);

        $quotation = Quotation::create([
            'number' => $service->nextQuotationNumber(),
            'customer_id' => $customer->id,
            'date' => $date,
            'valid_until' => $validUntil,
            'subtotal' => $totals['subtotal'],
            'vat_amount' => $totals['vat'],
            'total' => $totals['total'],
            'status' => 'draft',
            'notes' => $notes,
        ]);

        foreach ($lines as $line) {
            $quotation->lines()->create([
                'product_id' => $line['product_id'],
                'description' => $line['description'],
                'quantity' => $line['quantity'],
                'unit_price' => $line['unit_price'],
                'vat_rate' => $line['vat_rate'],
            ]);
        }

        return $quotation;
    }

    /** إنشاء فاتورة مسودة بسطور منتجات (بالاسم) وحساب إجمالياتها. */
    protected function makeInvoice(InvoiceService $service, Customer $customer, string $date, string $dueDate, array $items, ?int $quotationId = null): Invoice
    {
        $lines = $this->resolveItems($items);
        $totals = $service->totals($lines);

        $invoice = Invoice::create([
            'number' => $service->nextNumber(),
            'customer_id' => $customer->id,
            'quotation_id' => $quotationId,
            'date' => $date,
            'due_date' => $dueDate,
            'subtotal' => $totals['subtotal'],
            'vat_amount' => $totals['vat'],
            'total' => $totals['total'],
            'paid_amount' => 0,
            'status' => 'draft',
        ]);

        foreach ($lines as $line) {
            $invoice->lines()->create([
                'product_id' => $line['product_id'],
                'description' => $line['description'],
                'quantity' => $line['quantity'],
                'unit_price' => $line['unit_price'],
                'vat_rate' => $line['vat_rate'],
                'line_total' => round($line['quantity'] * $line['unit_price'], 2),
            ]);
        }

        return $invoice;
    }

    /** تحويل عناصر [اسم المنتج + الكمية] إلى سطور كاملة بسعر البيع. */
    protected function resolveItems(array $items): array
    {
        $lines = [];

        foreach ($items as $item) {
            $product = Product::where('name', $item['name'])->firstOrFail();

            $lines[] = [
                'product_id' => $product->id,
                'description' => $product->name,
                'quantity' => (int) $item['quantity'],
                'unit_price' => (float) $product->sale_price,
                'vat_rate' => (float) $product->vat_rate,
            ];
        }

        return $lines;
    }
}
