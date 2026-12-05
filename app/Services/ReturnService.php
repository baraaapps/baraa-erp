<?php

namespace App\Services;

use App\Models\BillLine;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\PurchaseReturn;
use App\Models\SalesReturn;
use App\Models\SupplierBill;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * خدمة المرتجعات والإشعارات (v1.3).
 *
 * - مرتجع مبيعات: يعيد (جزءًا من) فاتورة مصدرة إلى المخزون، ويرحّل قيدًا
 *   عكسيًا (مدين إيرادات 4010 + ضريبة مستحقة 2020 / دائن عملاء 1030)
 *   مع عكس تكلفة البضاعة (مدين مخزون 1040 / دائن 5010)، ويُخفّض المتبقي
 *   على الفاتورة ورصيد العميل. مستند المرتجع نفسه هو الإشعار الدائن.
 * - مرتجع مشتريات: العكس — إخراج من المخزون، قيد عكسي
 *   (مدين موردون 2010 / دائن مخزون 1040 + ضريبة مدخلة 1060)، ويُخفّض
 *   المتبقي على فاتورة المورد ورصيد المورد. مستند المرتجع نفسه هو الإشعار المدين.
 *
 * كل حركة مخزون تمر عبر StockService بسجل حركة (مرجع sales_return /
 * purchase_return) فتبقى تقارير المخزون متسقة. إرجاع كمية أكبر من
 * المُفوترة يُرفض باستثناء InvalidArgumentException.
 */
class ReturnService
{
    /**
     * إنشاء مرتجع مبيعات من فاتورة مصدرة.
     *
     * (v1.7: المرتجع يردّ السعر بعد الخصم لا سعر القائمة — تُمرَّر نسبة
     * خصم السطر الأصلي إلى InvoiceService::totals() فيُحسب الصافي
     * والضريبة على المبلغ المخصوم، وتُحفظ نسبة الخصم وسعر الوحدة بعد
     * الخصم على سطر المرتجع.)
     *
     * @param  array<int, array{invoice_line_id: int, quantity: int}>  $lines
     */
    public function createSalesReturn(Invoice $invoice, array $lines, ?string $date = null, ?string $notes = null): SalesReturn
    {
        if (! in_array($invoice->status, ['issued', 'partially_paid', 'paid', 'overdue'], true)) {
            throw new InvalidArgumentException('لا يمكن إرجاع فاتورة مسودة أو غير مصدرة (حالتها الحالية: '.$invoice->status.').');
        }

        $invoice->loadMissing('lines');
        $resolved = $this->resolveSalesLines($invoice, $lines);

        if (empty($resolved)) {
            throw new InvalidArgumentException('أضف بندًا واحدًا على الأقل للمرتجع.');
        }

        $totals = app(InvoiceService::class)->totals($resolved);
        // (v1.7: totals()['subtotal'] هو الإجمالي قبل الخصم؛ صافي المرتجع
        // والإشعار الدائن هو الصافي بعد الخصم، فيُستخدم للقيد العكسي.)
        $netSubtotal = round($totals['subtotal'] - $totals['discount'], 2);

        return DB::transaction(function () use ($invoice, $resolved, $totals, $netSubtotal, $date, $notes) {
            $return = SalesReturn::create([
                'number' => $this->nextSalesReturnNumber(),
                'invoice_id' => $invoice->id,
                'customer_id' => $invoice->customer_id,
                'date' => $date ?? now()->format('Y-m-d'),
                'subtotal' => $netSubtotal,
                'vat_amount' => $totals['vat'],
                'total' => $totals['total'],
                'status' => 'posted',
                'notes' => $notes,
            ]);

            foreach ($resolved as $row) {
                $return->lines()->create([
                    'invoice_line_id' => $row['invoice_line_id'],
                    'product_id' => $row['product_id'],
                    'description' => $row['description'],
                    'quantity' => $row['quantity'],
                    'unit_price' => $row['discounted_unit_price'],
                    'discount_percent' => $row['discount_percent'],
                    'vat_rate' => $row['vat_rate'],
                    'line_total' => round($row['quantity'] * $row['discounted_unit_price'], 2),
                ]);
            }

            // إعادة الكميات إلى المخزون (المستودع الرئيسي 1) عبر StockService.
            $stock = app(StockService::class);
            $cogs = 0.0;
            foreach ($resolved as $row) {
                if ($row['product_id']) {
                    $product = \App\Models\Product::find($row['product_id']);
                    $cost = $product ? (float) $product->cost_price : 0.0;
                    $cogs += round($row['quantity'] * $cost, 2);
                    $stock->move(
                        (int) $row['product_id'],
                        1,
                        (int) $row['quantity'],
                        'in',
                        'sales_return',
                        (int) $return->id,
                        $cost,
                        'مرتجع مبيعات '.$return->number
                    );
                }
            }
            $cogs = round($cogs, 2);

            $journal = app(JournalService::class);
            $returnDate = $return->date->format('Y-m-d');

            // قيد عكسي للمبيعات: مدين إيرادات + ضريبة مستحقة / دائن عملاء.
            // (v1.7: الإيرادات المعكوسة هي الصافي بعد الخصم.)
            if ($totals['total'] > 0) {
                $journalLines = [
                    ['account_code' => '4010', 'debit' => $netSubtotal, 'credit' => 0, 'description' => 'مرتجع مبيعات '.$return->number],
                ];
                if ($totals['vat'] > 0) {
                    $journalLines[] = ['account_code' => '2020', 'debit' => $totals['vat'], 'credit' => 0, 'description' => 'ضريبة مرتجع '.$return->number];
                }
                $journalLines[] = ['account_code' => '1030', 'debit' => 0, 'credit' => $totals['total'], 'description' => 'مرتجع فاتورة '.$invoice->number];

                $journal->post(
                    $returnDate,
                    'مرتجع مبيعات '.$return->number.' — فاتورة '.$invoice->number,
                    $journalLines,
                    'sales_return',
                    (int) $return->id
                );
            }

            // عكس تكلفة البضاعة: مدين مخزون / دائن تكلفة بضاعة مباعة.
            if ($cogs > 0) {
                $journal->post(
                    $returnDate,
                    'عكس تكلفة بضاعة — مرتجع '.$return->number,
                    [
                        ['account_code' => '1040', 'debit' => $cogs, 'credit' => 0, 'description' => 'مخزون مرتجع '.$return->number],
                        ['account_code' => '5010', 'debit' => 0, 'credit' => $cogs, 'description' => 'تكلفة بضاعة مرتجعة '.$return->number],
                    ],
                    'sales_return',
                    (int) $return->id
                );
            }

            // تخفيض المتبقي على الفاتورة (ومن ثم رصيد العميل وأعمار الذمم).
            $invoice->returned_amount = round((float) $invoice->returned_amount + $totals['total'], 2);
            $invoice->save();

            return $return->fresh();
        });
    }

    /**
     * إنشاء مرتجع مشتريات من فاتورة مورد مستلمة.
     *
     * @param  array<int, array{bill_line_id: int, quantity: int}>  $lines
     */
    public function createPurchaseReturn(SupplierBill $bill, array $lines, ?string $date = null, ?string $notes = null): PurchaseReturn
    {
        if (! in_array($bill->status, ['issued', 'partially_paid', 'paid'], true)) {
            throw new InvalidArgumentException('لا يمكن إرجاع فاتورة مورد مسودة أو غير مستلمة (حالتها الحالية: '.$bill->statusLabel().').');
        }

        $bill->loadMissing('lines');
        $resolved = $this->resolvePurchaseLines($bill, $lines);

        if (empty($resolved)) {
            throw new InvalidArgumentException('أضف بندًا واحدًا على الأقل للمرتجع.');
        }

        $totals = app(PurchaseService::class)->totals($resolved);

        return DB::transaction(function () use ($bill, $resolved, $totals, $date, $notes) {
            $return = PurchaseReturn::create([
                'number' => $this->nextPurchaseReturnNumber(),
                'supplier_bill_id' => $bill->id,
                'supplier_id' => $bill->supplier_id,
                'date' => $date ?? now()->format('Y-m-d'),
                'subtotal' => $totals['subtotal'],
                'vat_amount' => $totals['vat'],
                'total' => $totals['total'],
                'status' => 'posted',
                'notes' => $notes,
            ]);

            foreach ($resolved as $row) {
                $return->lines()->create([
                    'bill_line_id' => $row['bill_line_id'],
                    'product_id' => $row['product_id'],
                    'description' => $row['description'],
                    'quantity' => $row['quantity'],
                    'unit_price' => $row['unit_price'],
                    'vat_rate' => $row['vat_rate'],
                    'line_total' => round($row['quantity'] * $row['unit_price'], 2),
                ]);
            }

            // إخراج الكميات المرتجعة من المخزون (المستودع الرئيسي 1).
            // StockService يرفض الإخراج إن تجاوز المخزون المتاح.
            $stock = app(StockService::class);
            foreach ($resolved as $row) {
                if ($row['product_id']) {
                    $stock->move(
                        (int) $row['product_id'],
                        1,
                        (int) $row['quantity'],
                        'out',
                        'purchase_return',
                        (int) $return->id,
                        (float) $row['unit_price'],
                        'مرتجع مشتريات '.$return->number
                    );
                }
            }

            // قيد عكسي للاستلام: مدين موردون / دائن مخزون + ضريبة مدخلة.
            if ($totals['total'] > 0) {
                $journalLines = [
                    ['account_code' => '2010', 'debit' => $totals['total'], 'credit' => 0, 'description' => 'مرتجع فاتورة مورد '.$bill->number],
                    ['account_code' => '1040', 'debit' => 0, 'credit' => $totals['subtotal'], 'description' => 'مخزون مرتجع '.$return->number],
                ];
                if ($totals['vat'] > 0) {
                    $journalLines[] = ['account_code' => '1060', 'debit' => 0, 'credit' => $totals['vat'], 'description' => 'ضريبة مدخلة مرتجعة '.$return->number];
                }

                app(JournalService::class)->post(
                    $return->date->format('Y-m-d'),
                    'مرتجع مشتريات '.$return->number.' — فاتورة '.$bill->number,
                    $journalLines,
                    'purchase_return',
                    (int) $return->id
                );
            }

            // تخفيض المتبقي على فاتورة المورد (ومن ثم رصيد المورد وأعمار الذمم).
            $bill->returned_amount = round((float) $bill->returned_amount + $totals['total'], 2);
            $bill->save();

            return $return->fresh();
        });
    }

    /**
     * مطابقة سطور الطلب مع سطور الفاتورة الأصلية والتحقق من الكميات القابلة للإرجاع.
     * (v1.7: تُمرَّر نسبة خصم السطر الأصلي فيُحسب المرتجع على السعر بعد
     * الخصم؛ 'discounted_unit_price' هو سعر الوحدة بعد الخصم للعرض والتخزين.)
     *
     * @return array<int, array{invoice_line_id: int, product_id: ?int, description: string, quantity: int, unit_price: float, discount_percent: float, discounted_unit_price: float, vat_rate: float}>
     */
    protected function resolveSalesLines(Invoice $invoice, array $lines): array
    {
        $resolved = [];
        $byId = $invoice->lines->keyBy('id');
        $requested = [];

        foreach ($lines as $line) {
            $lineId = (int) ($line['invoice_line_id'] ?? 0);
            $quantity = (int) ($line['quantity'] ?? 0);

            if (! $byId->has($lineId)) {
                throw new InvalidArgumentException('سطر الفاتورة غير موجود ('.$lineId.').');
            }

            if ($quantity <= 0) {
                throw new InvalidArgumentException('كمية الإرجاع يجب أن تكون أكبر من صفر.');
            }

            /** @var InvoiceLine $original */
            $original = $byId->get($lineId);
            // تراكم الكميات المطلوبة لنفس السطر داخل الطلب الواحد حتى لا
            // يتجاوز مجموعها الكمية القابلة للإرجاع.
            $requested[$lineId] = ($requested[$lineId] ?? 0) + $quantity;
            $returnable = $invoice->returnableQuantityForLine($original);

            if ($requested[$lineId] > $returnable) {
                throw new InvalidArgumentException(
                    'كمية الإرجاع ('.$requested[$lineId].') تتجاوز الكمية المتبقية القابلة للإرجاع ('.$returnable.') للبند «'.$original->description.'».'
                );
            }

            $resolved[] = [
                'invoice_line_id' => $lineId,
                'product_id' => $original->product_id,
                'description' => $original->description,
                'quantity' => $quantity,
                'unit_price' => (float) $original->unit_price,
                'discount_percent' => (float) $original->discount_percent,
                'discounted_unit_price' => $original->netUnitPrice(),
                'vat_rate' => (float) $original->vat_rate,
            ];
        }

        return $resolved;
    }

    /**
     * مطابقة سطور الطلب مع سطور فاتورة المورد والتحقق من الكميات.
     *
     * @return array<int, array{bill_line_id: int, product_id: ?int, description: string, quantity: int, unit_price: float, vat_rate: float}>
     */
    protected function resolvePurchaseLines(SupplierBill $bill, array $lines): array
    {
        $resolved = [];
        $byId = $bill->lines->keyBy('id');
        $requested = [];

        foreach ($lines as $line) {
            $lineId = (int) ($line['bill_line_id'] ?? 0);
            $quantity = (int) ($line['quantity'] ?? 0);

            if (! $byId->has($lineId)) {
                throw new InvalidArgumentException('سطر فاتورة المورد غير موجود ('.$lineId.').');
            }

            if ($quantity <= 0) {
                throw new InvalidArgumentException('كمية الإرجاع يجب أن تكون أكبر من صفر.');
            }

            /** @var BillLine $original */
            $original = $byId->get($lineId);
            $requested[$lineId] = ($requested[$lineId] ?? 0) + $quantity;
            $returnable = $bill->returnableQuantityForLine($original);

            if ($requested[$lineId] > $returnable) {
                throw new InvalidArgumentException(
                    'كمية الإرجاع ('.$requested[$lineId].') تتجاوز الكمية المتبقية القابلة للإرجاع ('.$returnable.') للبند «'.$original->description.'».'
                );
            }

            $resolved[] = [
                'bill_line_id' => $lineId,
                'product_id' => $original->product_id,
                'description' => $original->description,
                'quantity' => $quantity,
                'unit_price' => (float) $original->unit_price,
                'vat_rate' => (float) $original->vat_rate,
            ];
        }

        return $resolved;
    }

    public function nextSalesReturnNumber(): string
    {
        return 'SR-'.now()->format('Y').'-'.str_pad((string) (SalesReturn::count() + 1), 4, '0', STR_PAD_LEFT);
    }

    public function nextPurchaseReturnNumber(): string
    {
        return 'PR-'.now()->format('Y').'-'.str_pad((string) (PurchaseReturn::count() + 1), 4, '0', STR_PAD_LEFT);
    }
}
