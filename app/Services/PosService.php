<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\InvoicePayment;
use App\Models\Product;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * خدمة نقاط البيع (v1.5).
 *
 * البيع الكامل يمرّ عبر خط أنابيب الفواتير الموجود — لا يكرّر منطق
 * القيود أو المخزون أو ZATCA:
 *  - إنشاء فاتورة مسودة (source = 'pos') ثم InvoiceService::issue()
 *    (قيد مبيعات + قيد تكلفة + خصم مخزون + توليد ZATCA TLV)
 *  - ثم InvoiceService::recordPayment() بالمبلغ كاملًا (نقدي أو بطاقة مدى)
 *    فيصبح وضع الفاتورة 'paid' فورًا.
 * البيع بأكثر من المتاح يُرفَض قبل إنشاء أي شيء.
 */
class PosService
{
    /** اسم عميل الكاشير الافتراضي (عميل نقدي بلا بيانات). */
    public const WALK_IN_NAME = 'عميل نقدي';

    /** طرق الدفع في نقاط البيع: نقدي أو بطاقة (مدى). */
    public const METHODS = ['cash', 'card'];

    /**
     * الباقي المُعاد للعميل = المستلم − الإجمالي (مقرب لهللتين).
     * سالب إن كان المستلم أقل من الإجمالي (يُرفَض قبل الوصول هنا).
     */
    public static function changeFor(float $total, float $tendered): float
    {
        return round($tendered - $total, 2);
    }

    /** عميل الكاشير الافتراضي (يُنشأ عند أول استخدام). */
    public function walkInCustomer(): Customer
    {
        return Customer::firstOrCreate(
            ['name' => self::WALK_IN_NAME],
            ['city' => 'الرياض', 'is_active' => true]
        );
    }

    /**
     * بحث المنتجات النشطة بالاسم أو SKU أو الباركود (للبحث السريع وقارئ الباركود).
     */
    public function searchProducts(string $query, int $limit = 20): Collection
    {
        $query = trim($query);

        return Product::where('is_active', true)
            ->when($query !== '', function ($q) use ($query) {
                $q->where(function ($w) use ($query) {
                    $w->where('name', 'like', '%'.$query.'%')
                        ->orWhere('sku', 'like', '%'.$query.'%')
                        ->orWhere('barcode', 'like', '%'.$query.'%');
                });
            })
            ->orderBy('name')
            ->limit($limit)
            ->get();
    }

    /**
     * إتمام بيع نقاط بيع كامل.
     *
     * @param  array<int, array{product_id:int, quantity:int}>  $lines
     * @param  string  $method  'cash' (نقدي) أو 'card' (بطاقة مدى)
     * @param  float  $tendered  المبلغ المستلم من العميل (نقدي فقط؛ للبطاقة = الإجمالي)
     * @return Invoice فاتورة مصدرة ومدفوعة بالكامل (source = 'pos')
     *
     * @throws InvalidArgumentException إن كانت السطور فارغة، أو منتج غير موجود/غير نشط،
     *         أو كمية <= 0، أو الكمية تتجاوز مخزون المستودع الرئيسي،
     *         أو المبلغ النقدي المستلم أقل من الإجمالي.
     */
    public function completeSale(array $lines, ?int $customerId, string $method, float $tendered, ?string $reference = null): Invoice
    {
        if (! in_array($method, self::METHODS, true)) {
            throw new InvalidArgumentException('طريقة الدفع غير صحيحة.');
        }

        if (empty($lines)) {
            throw new InvalidArgumentException('أضف منتجًا واحدًا على الأقل لإتمام البيع.');
        }

        $invoiceService = app(InvoiceService::class);
        $stock = app(StockService::class);
        $pricing = app(PricingService::class);
        $customer = $customerId ? Customer::find($customerId) : null;

        // تطبيع السطور والتحقق من المخزون قبل إنشاء أي شيء.
        // (v1.7: سعر الوحدة والخصم يُحلّان عبر PricingService — قائمة أسعار
        // العميل + أفضل خصم منطبق — فيمرّ البيع بنفس خط أنابيب الفواتير.)
        $clean = [];
        foreach ($lines as $line) {
            $productId = (int) ($line['product_id'] ?? 0);
            $quantity = (int) ($line['quantity'] ?? 0);
            $product = Product::find($productId);

            if (! $product || ! $product->is_active) {
                throw new InvalidArgumentException('منتج غير موجود أو غير نشط.');
            }
            if ($quantity <= 0) {
                throw new InvalidArgumentException('الكمية يجب أن تكون أكبر من صفر.');
            }

            $available = $stock->currentStock($product->id, 1);
            if ($quantity > $available) {
                throw new InvalidArgumentException(
                    'الكمية المطلوبة من «'.$product->name.'» ('.$quantity.') تتجاوز المتاح في المستودع ('.$available.').'
                );
            }

            $clean[] = $pricing->resolveLine($customer, [
                'product_id' => $product->id,
                'description' => $product->name,
                'quantity' => $quantity,
                'unit_price' => null,
                'vat_rate' => (float) $product->vat_rate,
            ]);
        }

        $totals = $invoiceService->totals($clean);
        $total = $totals['total'];
        $tendered = round($tendered, 2);

        if ($method === 'cash' && $tendered < $total) {
            throw new InvalidArgumentException(
                'المبلغ المستلم ('.number_format($tendered, 2).' ر.س) أقل من إجمالي البيع ('.number_format($total, 2).' ر.س).'
            );
        }
        if ($method === 'card') {
            $tendered = $total;
        }
        $change = $method === 'cash' ? self::changeFor($total, $tendered) : 0.0;

        return DB::transaction(function () use ($invoiceService, $clean, $totals, $total, $customerId, $method, $tendered, $change, $reference) {
            $invoice = Invoice::create([
                'number' => $invoiceService->nextNumber(),
                'customer_id' => $customerId ?: $this->walkInCustomer()->id,
                'date' => now()->format('Y-m-d'),
                'due_date' => now()->format('Y-m-d'),
                'subtotal' => $totals['subtotal'],
                'discount_amount' => $totals['discount'],
                'vat_amount' => $totals['vat'],
                'total' => $total,
                'paid_amount' => 0,
                'status' => 'draft',
                'source' => 'pos',
                'notes' => 'بيع نقاط بيع',
            ]);

            foreach ($clean as $line) {
                $invoice->lines()->create([
                    'product_id' => $line['product_id'],
                    'description' => $line['description'],
                    'quantity' => $line['quantity'],
                    'unit_price' => $line['unit_price'],
                    'vat_rate' => $line['vat_rate'],
                    'discount_percent' => $line['discount_percent'],
                    'discount_amount' => $line['discount_amount'],
                    'line_total' => $line['line_total'],
                ]);
            }

            // خط الأنابيب الموجود: قيود + خصم مخزون + QR — ثم الدفعة الكاملة.
            $invoiceService->issue($invoice);

            $payment = $invoiceService->recordPayment(
                $invoice,
                $total,
                $method === 'card' ? 'mada' : 'cash',
                $reference ?? ($method === 'card' ? 'بطاقة — نقاط بيع' : 'نقدي — نقاط بيع')
            );

            $payment->update([
                'tendered_amount' => $tendered,
                'change_amount' => $change,
            ]);

            return $invoice->fresh(['lines', 'payments', 'customer']);
        });
    }

    /**
     * ملخص نهاية اليوم لمبيعات نقاط البيع في تاريخ معيّن (الافتراضي: اليوم).
     *
     * @return array ['date','count','total','cash_total','card_total','cash_count','card_count']
     */
    public function dailySummary(?string $date = null): array
    {
        $date = $date ?? now()->format('Y-m-d');

        $invoices = Invoice::where('source', 'pos')
            ->whereDate('date', $date)
            ->with('payments')
            ->get();

        $cashTotal = 0.0;
        $cardTotal = 0.0;
        $cashCount = 0;
        $cardCount = 0;

        foreach ($invoices as $invoice) {
            foreach ($invoice->payments as $payment) {
                if ($payment->method === 'cash') {
                    $cashTotal += (float) $payment->amount;
                    $cashCount++;
                } else {
                    // مدى/بنك/تحويل = بطاقة في نقاط البيع
                    $cardTotal += (float) $payment->amount;
                    $cardCount++;
                }
            }
        }

        return [
            'date' => $date,
            'count' => $invoices->count(),
            'total' => round($invoices->sum(fn (Invoice $i) => (float) $i->total), 2),
            'cash_total' => round($cashTotal, 2),
            'card_total' => round($cardTotal, 2),
            'cash_count' => $cashCount,
            'card_count' => $cardCount,
        ];
    }

    /** آخر دفعة في فاتورة نقاط بيع (لها المستلم والباقي في الإيصال). */
    public function lastPayment(Invoice $invoice): ?InvoicePayment
    {
        return $invoice->payments()->orderByDesc('id')->first();
    }
}
