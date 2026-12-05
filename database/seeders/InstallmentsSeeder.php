<?php

namespace Database\Seeders;

use App\Models\Customer;
use App\Models\InstallmentPlan;
use App\Models\Invoice;
use App\Models\Product;
use App\Services\InstallmentService;
use App\Services\InvoiceService;
use Illuminate\Database\Seeder;

/**
 * بذرة التقسيط (v1.6): فاتورة مصدرة لشركة صفا (لابتوبان، 6,897.70 ر.س)
 * عليها خطة 6 أقساط شهرية من 2026-10-05 — الأول مُحصَّل، الثاني متأخر
 * (2026-11-05)، الثالث يستحق اليوم (2026-12-05)، والباقي قادم.
 * تُزرع بعد SalesSeeder.
 */
class InstallmentsSeeder extends Seeder
{
    public function run(): void
    {
        if (InstallmentPlan::count() > 0) {
            return;
        }

        $customer = Customer::where('name', 'شركة صفا')->first();
        $product = Product::where('name', 'لابتوب HP 250')->first();

        if (! $customer || ! $product) {
            return;
        }

        $invoiceService = app(InvoiceService::class);
        $invoice = Invoice::create([
            'number' => $invoiceService->nextNumber(),
            'customer_id' => $customer->id,
            'date' => '2026-10-01',
            'due_date' => '2026-11-01',
            'subtotal' => 2 * 2999,
            'vat_amount' => round(2 * 2999 * 0.15, 2),
            'total' => round(2 * 2999 * 1.15, 2),
            'paid_amount' => 0,
            'status' => 'draft',
        ]);
        $invoice->lines()->create([
            'product_id' => $product->id,
            'description' => 'لابتوب HP 250',
            'quantity' => 2,
            'unit_price' => 2999,
            'vat_rate' => 15,
            'line_total' => 2 * 2999,
        ]);
        $invoiceService->issue($invoice->fresh());

        $service = app(InstallmentService::class);
        $plan = $service->createPlan($invoice->fresh(), 6, '2026-10-05', 0, 'خطة تجريبية — تقسيط على 6 أشهر');

        // تحصيل القسط الأول (2026-10-05) حتى تظهر كل الحالات في الواجهة.
        $first = $plan->installments()->where('sequence', 1)->firstOrFail();
        $service->collect($first, (float) $first->amount, 'cash', 'تحصيل تجريبي — القسط الأول');
    }
}
