<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\InvoicePayment;
use App\Models\Quotation;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * خدمة الفواتير (وحدة المبيعات).
 *
 * تعتمد على خدمات الوحدات الأخرى عبر الحاوية حسب المواصفة:
 *  - JournalService  (المحاسبة) لترحيل القيود
 *  - StockService    (المخزون) لخصم الكميات
 *  - VatService      (المحاسبة) لحساب الضريبة
 *  - ZatcaService    (الفوترة الإلكترونية) لتوليد TLV
 *
 * ملاحظة تكامل: هذه الخدمات تُبنى بالتوازي من عمّال آخرين وقد لا تكون
 * موجودة بعد. الكود مكتوب ضد واجهات المواصفة تماماً.
 */
class InvoiceService
{
    /**
     * حساب الإجماليات من سطور: كل سطر qty*unit_price، ضريبة 15% من صافي السطر.
     * كل سطر: ['quantity'=>, 'unit_price'=>, 'vat_rate'=>? (افتراضي 15)].
     *
     * @return array ['subtotal'=>, 'vat'=>, 'total'=>]
     */
    public function totals(array $lines): array
    {
        $subtotal = 0.0;
        $vat = 0.0;

        foreach ($lines as $line) {
            $quantity = (float) ($line['quantity'] ?? 0);
            $unitPrice = (float) ($line['unit_price'] ?? 0);
            $rate = (float) ($line['vat_rate'] ?? 15.0);

            $net = round($quantity * $unitPrice, 2);
            $subtotal += $net;
            // ضريبة القيمة المضافة عبر VatService؛ إن لم تكن الوحدة موجودة بعد
            // (بناء متوازٍ) نستخدم الصيغة نفسها حرفياً: round(net*rate/100, 2).
            $vat += class_exists(VatService::class)
                ? VatService::vatOn($net, $rate)
                : round($net * $rate / 100, 2);
        }

        $subtotal = round($subtotal, 2);
        $vat = round($vat, 2);

        return [
            'subtotal' => $subtotal,
            'vat' => $vat,
            'total' => round($subtotal + $vat, 2),
        ];
    }

    /**
     * إنشاء فاتورة مسودة من عرض سعر: نسخ السطور والإجماليات.
     */
    public function createFromQuotation(Quotation $quotation): Invoice
    {
        $quotation->loadMissing('lines');

        $lines = $quotation->lines->map(fn ($line) => [
            'quantity' => $line->quantity,
            'unit_price' => (float) $line->unit_price,
            'vat_rate' => (float) $line->vat_rate,
        ])->all();

        $totals = $this->totals($lines);

        return DB::transaction(function () use ($quotation, $totals) {
            $invoice = Invoice::create([
                'number' => $this->nextNumber(),
                'customer_id' => $quotation->customer_id,
                'quotation_id' => $quotation->id,
                'date' => now()->format('Y-m-d'),
                'due_date' => now()->addDays(30)->format('Y-m-d'),
                'subtotal' => $totals['subtotal'],
                'vat_amount' => $totals['vat'],
                'total' => $totals['total'],
                'paid_amount' => 0,
                'status' => 'draft',
            ]);

            foreach ($quotation->lines as $line) {
                $invoice->lines()->create([
                    'product_id' => $line->product_id,
                    'description' => $line->description,
                    'quantity' => $line->quantity,
                    'unit_price' => $line->unit_price,
                    'vat_rate' => $line->vat_rate,
                    'line_total' => round($line->quantity * (float) $line->unit_price, 2),
                ]);
            }

            return $invoice;
        });
    }

    /**
     * إصدار الفاتورة (مسودة → مصدرة):
     *  - قيد المبيعات: مدين 1030 الإجمالي / دائن 4010 الصافي / دائن 2020 الضريبة
     *  - قيد تكلفة البضاعة: مدين 5010 / دائن 1040 (إن وُجدت تكلفة)
     *  - خصم المخزون من المستودع 1 عبر StockService
     *  - توليد ZATCA TLV وحفظه في zatca_qr
     * يرمي استثناءً إن لم تكن للفاتورة سطور أو كانت مصدرة من قبل.
     */
    public function issue(Invoice $invoice): void
    {
        $invoice->loadMissing('lines');

        if ($invoice->lines->isEmpty()) {
            throw new InvalidArgumentException('لا يمكن إصدار فاتورة بلا سطور.');
        }

        if ($invoice->status !== 'draft') {
            throw new InvalidArgumentException('الفاتورة مصدرة بالفعل أو ليست في حالة مسودة.');
        }

        DB::transaction(function () use ($invoice) {
            $journal = app(JournalService::class);

            // قيد المبيعات: مدين العملاء / دائن الإيرادات + ضريبة مستحقة
            $journal->post(
                $invoice->date->format('Y-m-d'),
                'فاتورة مبيعات '.$invoice->number,
                [
                    ['account_code' => '1030', 'debit' => round((float) $invoice->total, 2), 'credit' => 0, 'description' => 'فاتورة '.$invoice->number],
                    ['account_code' => '4010', 'debit' => 0, 'credit' => round((float) $invoice->subtotal, 2), 'description' => 'إيرادات مبيعات '.$invoice->number],
                    ['account_code' => '2020', 'debit' => 0, 'credit' => round((float) $invoice->vat_amount, 2), 'description' => 'ضريبة القيمة المضافة '.$invoice->number],
                ],
                'invoice',
                $invoice->id
            );

            // تكلفة البضاعة المباعة = مجموع qty * cost_price
            $cogs = 0.0;
            foreach ($invoice->lines as $line) {
                $cost = 0.0;
                if ($line->product_id && class_exists(\App\Models\Product::class)) {
                    $product = \App\Models\Product::find($line->product_id);
                    $cost = $product ? (float) $product->cost_price : 0.0;
                }
                $cogs += round($line->quantity * $cost, 2);
            }
            $cogs = round($cogs, 2);

            if ($cogs > 0) {
                $journal->post(
                    $invoice->date->format('Y-m-d'),
                    'تكلفة بضاعة مباعة — فاتورة '.$invoice->number,
                    [
                        ['account_code' => '5010', 'debit' => $cogs, 'credit' => 0, 'description' => 'تكلفة بضاعة '.$invoice->number],
                        ['account_code' => '1040', 'debit' => 0, 'credit' => $cogs, 'description' => 'مخزون '.$invoice->number],
                    ],
                    'invoice',
                    $invoice->id
                );
            }

            // خصم المخزون من المستودع الرئيسي (1)
            $stock = app(StockService::class);
            foreach ($invoice->lines as $line) {
                if ($line->product_id) {
                    $stock->move(
                        (int) $line->product_id,
                        1,
                        (int) $line->quantity,
                        'out',
                        'invoice',
                        (int) $invoice->id
                    );
                }
            }

            // توليد ZATCA TLV وحفظه (base64) في zatca_qr
            $zatca = app(ZatcaService::class);
            $tlv = $zatca->tlv(
                (string) config('erp.company.name'),
                (string) config('erp.company.vat_number'),
                now()->toIso8601String(),
                round((float) $invoice->total, 2),
                round((float) $invoice->vat_amount, 2)
            );

            $invoice->zatca_qr = $tlv;
            $invoice->status = 'issued';
            $invoice->save();
        });
    }

    /**
     * تسجيل دفعة على فاتورة: قيد مدين 1010/1020 (نقدي/بنك حسب الطريقة)
     * دائن 1030، وتحديث paid_amount والحالة.
     * يرمي استثناءً إن كان المبلغ <= 0 أو تجاوز المتبقي.
     */
    public function recordPayment(Invoice $invoice, float $amount, string $method, ?string $reference = null): InvoicePayment
    {
        $amount = round($amount, 2);

        if ($amount <= 0) {
            throw new InvalidArgumentException('مبلغ الدفعة يجب أن يكون أكبر من صفر.');
        }

        if ($amount > $invoice->remaining()) {
            throw new InvalidArgumentException('مبلغ الدفعة يتجاوز المتبقي على الفاتورة ('.$invoice->remaining().' ر.س).');
        }

        // نقدي → الصندوق 1010؛ بنكي/تحويل/مدى (بطاقة) → البنك 1020.
        // (تصحيح v1.5: مدى دفعة بطاقة تُسوَّى في البنك لا في الصندوق.)
        $debitAccount = in_array($method, ['bank', 'transfer', 'mada'], true) ? '1020' : '1010';

        return DB::transaction(function () use ($invoice, $amount, $method, $reference, $debitAccount) {
            app(JournalService::class)->post(
                now()->format('Y-m-d'),
                'دفعة على فاتورة '.$invoice->number,
                [
                    ['account_code' => $debitAccount, 'debit' => $amount, 'credit' => 0, 'description' => 'دفعة فاتورة '.$invoice->number],
                    ['account_code' => '1030', 'debit' => 0, 'credit' => $amount, 'description' => 'دفعة فاتورة '.$invoice->number],
                ],
                'invoice_payment',
                $invoice->id
            );

            $payment = $invoice->payments()->create([
                'date' => now()->format('Y-m-d'),
                'amount' => $amount,
                'method' => $method,
                'reference' => $reference,
            ]);

            $invoice->paid_amount = round((float) $invoice->paid_amount + $amount, 2);
            $invoice->status = $invoice->paid_amount >= (float) $invoice->total
                ? 'paid'
                : 'partially_paid';
            $invoice->save();

            return $payment;
        });
    }

    /**
     * رقم الفاتورة التالي: INV-YYYY-NNNN من عدد الفواتير + 1.
     */
    public function nextNumber(): string
    {
        return 'INV-'.now()->format('Y').'-'.str_pad((string) (Invoice::count() + 1), 4, '0', STR_PAD_LEFT);
    }

    /**
     * رقم عرض السعر التالي: QT-YYYY-NNNN.
     */
    public function nextQuotationNumber(): string
    {
        return 'QT-'.now()->format('Y').'-'.str_pad((string) (\App\Models\Quotation::count() + 1), 4, '0', STR_PAD_LEFT);
    }
}
