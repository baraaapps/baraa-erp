<?php

namespace Database\Seeders;

use App\Models\Invoice;
use App\Models\SupplierBill;
use App\Services\ReturnService;
use Illuminate\Database\Seeder;

/**
 * بذرة المرتجعات (v1.3): مرتجع مبيعات جزئي واحد + مرتجع مشتريات جزئي واحد،
 * عبر ReturnService حتى تبقى القيود والمخزون والأرصدة متسقة.
 * تُزرع بعد SalesSeeder و PurchasesSeeder.
 */
class ReturnsSeeder extends Seeder
{
    public function run(): void
    {
        $service = app(ReturnService::class);

        // مرتجع مبيعات: كرسي مكتب واحد من فاتورة شركة صفا (مصدرة ومدفوعة جزئياً).
        $invoice = Invoice::whereIn('status', ['issued', 'partially_paid', 'paid'])
            ->whereHas('lines', fn ($q) => $q->where('description', 'كرسي مكتب'))
            ->first();

        if ($invoice && $invoice->lines->isNotEmpty()) {
            $line = $invoice->lines->firstWhere('description', 'كرسي مكتب');
            if ($line) {
                $service->createSalesReturn($invoice, [
                    ['invoice_line_id' => $line->id, 'quantity' => 1],
                ], '2026-12-05', 'مرتجع تجريبي — كرسي به عيب مصنعي.');
            }
        }

        // مرتجع مشتريات: شاشتان من فاتورة شركة الخليج للتوريدات (مستلمة).
        $bill = SupplierBill::whereIn('status', ['issued', 'partially_paid', 'paid'])
            ->whereHas('lines', fn ($q) => $q->where('description', 'شاشة سامسونج 24'))
            ->first();

        if ($bill && $bill->lines->isNotEmpty()) {
            $line = $bill->lines->firstWhere('description', 'شاشة سامسونج 24');
            if ($line) {
                $service->createPurchaseReturn($bill, [
                    ['bill_line_id' => $line->id, 'quantity' => 2],
                ], '2026-12-05', 'مرتجع تجريبي — شاشتان معيبتان.');
            }
        }
    }
}
