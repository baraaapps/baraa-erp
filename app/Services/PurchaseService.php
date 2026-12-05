<?php

namespace App\Services;

use App\Models\BillLine;
use App\Models\PurchaseOrder;
use App\Models\SupplierBill;
use App\Models\SupplierPayment;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Purchases module service (spec section D).
 *
 * Calls JournalService (Accounting) and StockService (Inventory) via the
 * container — both are built by parallel workers against the interfaces in
 * baraa-erp-spec.md ("Shared service interfaces"). This service must NOT be
 * used before those two services (and their tables) exist.
 */
class PurchaseService
{
    /**
     * Totals for a set of lines. Each line: ['quantity'=>, 'unit_price'=>, 'vat_rate'=>?].
     * VAT is computed per line (15% of the line net by default) and rounded to 2 decimals.
     */
    public function totals(array $lines): array
    {
        // config('erp.vat_rate') when the app is booted; plain 15% otherwise
        // (so the pure unit tests run without a Laravel application).
        $defaultRate = 15.0;
        if (function_exists('app') && app()->bound('config')) {
            $defaultRate = (float) config('erp.vat_rate', 15.0);
        }
        $subtotal = 0.0;
        $vat = 0.0;

        foreach ($lines as $line) {
            $net = round((float) $line['quantity'] * (float) $line['unit_price'], 2);
            $rate = isset($line['vat_rate']) ? (float) $line['vat_rate'] : $defaultRate;
            $subtotal += $net;
            $vat += round($net * $rate / 100, 2);
        }

        $subtotal = round($subtotal, 2);
        $vat = round($vat, 2);

        return [
            'subtotal' => $subtotal,
            'vat' => $vat,
            'total' => round($subtotal + $vat, 2),
        ];
    }

    public function nextPoNumber(): string
    {
        return sprintf('PO-%s-%04d', now()->format('Y'), PurchaseOrder::count() + 1);
    }

    public function nextBillNumber(): string
    {
        return sprintf('BILL-%s-%04d', now()->format('Y'), SupplierBill::count() + 1);
    }

    /**
     * draft -> issued. Stock IN via StockService (warehouse 1, at unit_cost),
     * then posts journal: Dr 1040 subtotal / Dr 1060 vat / Cr 2010 total.
     *
     * @throws InvalidArgumentException when the bill is already issued or has no lines
     */
    public function receiveBill(SupplierBill $bill): void
    {
        if ($bill->status !== 'draft') {
            throw new InvalidArgumentException('لا يمكن استلام فاتورة ليست مسودة (حالتها الحالية: '.$bill->statusLabel().').');
        }

        $lines = $bill->lines()->get();
        if ($lines->isEmpty()) {
            throw new InvalidArgumentException('لا يمكن استلام فاتورة بدون بنود.');
        }

        DB::transaction(function () use ($bill, $lines) {
            $stock = app(StockService::class);
            foreach ($lines as $line) {
                if ($line->product_id) {
                    $stock->move(
                        (int) $line->product_id,
                        1,
                        (int) $line->quantity,
                        'in',
                        'supplier_bill',
                        (int) $bill->id,
                        (float) $line->unit_price
                    );
                }
            }

            app(JournalService::class)->post(
                $bill->date->format('Y-m-d'),
                'استلام فاتورة مورد '.$bill->number.' — '.$bill->supplier->name,
                [
                    ['account_code' => '1040', 'debit' => (float) $bill->subtotal, 'credit' => 0, 'description' => 'مخزون — فاتورة '.$bill->number],
                    ['account_code' => '1060', 'debit' => (float) $bill->vat_amount, 'credit' => 0, 'description' => 'ضريبة مدخلة — فاتورة '.$bill->number],
                    ['account_code' => '2010', 'debit' => 0, 'credit' => (float) $bill->total, 'description' => 'موردون — فاتورة '.$bill->number],
                ],
                'supplier_bill',
                (int) $bill->id
            );

            $bill->update(['status' => 'issued']);
        });
    }

    /**
     * Posts journal Dr 2010 / Cr 1010 (cash) or 1020 (bank/transfer),
     * updates paid_amount + status.
     *
     * @throws InvalidArgumentException when amount <= 0 or exceeds the remaining balance
     */
    public function recordPayment(SupplierBill $bill, float $amount, string $method, ?string $reference = null): SupplierPayment
    {
        $amount = round($amount, 2);

        if ($amount <= 0) {
            throw new InvalidArgumentException('مبلغ السداد يجب أن يكون أكبر من صفر.');
        }

        if ($amount > $bill->remaining()) {
            throw new InvalidArgumentException('مبلغ السداد ('.number_format($amount, 2).') أكبر من المتبقي ('.number_format($bill->remaining(), 2).').');
        }

        $creditAccount = $method === 'cash' ? '1010' : '1020';

        return DB::transaction(function () use ($bill, $amount, $method, $reference, $creditAccount) {
            $payment = SupplierPayment::create([
                'supplier_bill_id' => $bill->id,
                'date' => now()->format('Y-m-d'),
                'amount' => $amount,
                'method' => $method,
                'reference' => $reference,
            ]);

            app(JournalService::class)->post(
                now()->format('Y-m-d'),
                'سداد فاتورة مورد '.$bill->number.' — '.$bill->supplier->name,
                [
                    ['account_code' => '2010', 'debit' => $amount, 'credit' => 0, 'description' => 'سداد موردون — فاتورة '.$bill->number],
                    ['account_code' => $creditAccount, 'debit' => 0, 'credit' => $amount, 'description' => 'سداد فاتورة '.$bill->number],
                ],
                'supplier_payment',
                (int) $payment->id
            );

            $bill->paid_amount = round((float) $bill->paid_amount + $amount, 2);
            $bill->status = $bill->paid_amount >= (float) $bill->total ? 'paid' : 'partially_paid';
            $bill->save();

            return $payment;
        });
    }

    /**
     * Copies the PO lines into a new draft bill (same totals).
     */
    public function createBillFromPo(PurchaseOrder $po): SupplierBill
    {
        return DB::transaction(function () use ($po) {
            $bill = SupplierBill::create([
                'number' => $this->nextBillNumber(),
                'supplier_id' => $po->supplier_id,
                'purchase_order_id' => $po->id,
                'date' => now()->format('Y-m-d'),
                'subtotal' => $po->subtotal,
                'vat_amount' => $po->vat_amount,
                'total' => $po->total,
                'paid_amount' => 0,
                'status' => 'draft',
            ]);

            foreach ($po->lines as $line) {
                BillLine::create([
                    'supplier_bill_id' => $bill->id,
                    'product_id' => $line->product_id,
                    'description' => $line->description,
                    'quantity' => $line->quantity,
                    'unit_price' => $line->unit_price,
                    'vat_rate' => (float) config('erp.vat_rate', 15.0),
                    'line_total' => round($line->quantity * (float) $line->unit_price, 2),
                ]);
            }

            return $bill->fresh();
        });
    }
}
