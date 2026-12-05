<?php

namespace App\Http\Controllers\Api;

use App\Http\Requests\Api\RecordPaymentRequest;
use App\Http\Requests\Api\StoreInvoiceRequest;
use App\Models\Customer;
use App\Models\Invoice;
use App\Services\InvoiceService;
use App\Services\PricingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

/**
 * فواتير API (v1.9).
 *
 * الإنشاء يمرّ بنفس خط أنابيب الويب حرفيًا: تنظيف السطور، ثم
 * `PricingService::resolveLines()` (سعر قائمة العميل + أفضل خصم)، ثم
 * `InvoiceService::totals()`، ثم إنشاء المسودة. الإصدار عبر
 * `InvoiceService::issue()` (قيود + مخزون + ZATCA)، والدفعة عبر
 * `InvoiceService::recordPayment()` — بلا منطق مكرر.
 * القراءة تحت `sales.view`، والكتابة تحت `sales.manage`.
 */
class InvoicesApiController extends ApiController
{
    public function index(Request $request): JsonResponse
    {
        $query = Invoice::with(['customer', 'lines'])->withCount('lines');

        if ($request->query('customer_id') !== null) {
            $query->where('customer_id', (int) $request->query('customer_id'));
        }

        if ($request->query('status') !== null) {
            $query->where('status', $request->query('status'));
        }

        if ($request->query('source') !== null) {
            $query->where('source', $request->query('source'));
        }

        if ($request->query('date_from') !== null) {
            $query->whereDate('date', '>=', $request->query('date_from'));
        }

        if ($request->query('date_to') !== null) {
            $query->whereDate('date', '<=', $request->query('date_to'));
        }

        return $this->paginated(
            $query->orderByDesc('date')->orderByDesc('id')->paginate($this->perPage($request)),
            fn (Invoice $i) => $this->resource($i),
        );
    }

    public function show(Invoice $invoice): JsonResponse
    {
        $invoice->load(['customer', 'lines.product', 'payments', 'returns']);

        return $this->ok($this->resource($invoice, true));
    }

    public function store(StoreInvoiceRequest $request, InvoiceService $service): JsonResponse
    {
        $data = $request->validated();

        $lines = $this->cleanLines($data['lines']);
        if (empty($lines)) {
            return $this->error(
                'validation_error',
                'أضف بندًا واحدًا على الأقل.',
                'Add at least one line.',
                422,
                ['lines' => ['أضف بندًا واحدًا على الأقل.']],
                ['lines' => ['Add at least one line.']],
            );
        }

        $customer = Customer::find($data['customer_id']);
        $lines = app(PricingService::class)->resolveLines($customer, $lines);
        $totals = $service->totals($lines);

        $invoice = Invoice::create([
            'number' => $service->nextNumber(),
            'customer_id' => $data['customer_id'],
            'quotation_id' => $data['quotation_id'] ?? null,
            'date' => $data['date'],
            'due_date' => $data['due_date'] ?? null,
            'subtotal' => $totals['subtotal'],
            'discount_amount' => $totals['discount'],
            'vat_amount' => $totals['vat'],
            'total' => $totals['total'],
            'paid_amount' => 0,
            'status' => 'draft',
            'source' => 'regular',
            'notes' => $data['notes'] ?? null,
        ]);

        foreach ($lines as $line) {
            $invoice->lines()->create([
                'product_id' => $line['product_id'] ?? null,
                'description' => $line['description'],
                'quantity' => $line['quantity'],
                'unit_price' => $line['unit_price'],
                'vat_rate' => $line['vat_rate'] ?? 15,
                'discount_percent' => $line['discount_percent'],
                'discount_amount' => $line['discount_amount'],
                'line_total' => $line['line_total'],
            ]);
        }

        $invoice->load(['customer', 'lines.product', 'payments']);

        return $this->ok($this->resource($invoice, true), 201);
    }

    public function issue(Invoice $invoice, InvoiceService $service): JsonResponse
    {
        try {
            $service->issue($invoice);
        } catch (InvalidArgumentException $e) {
            return $this->error('invalid_state', $e->getMessage(), 'The invoice cannot be issued in its current state.', 422);
        }

        $invoice->load(['customer', 'lines.product', 'payments']);

        return $this->ok($this->resource($invoice, true));
    }

    public function recordPayment(RecordPaymentRequest $request, Invoice $invoice, InvoiceService $service): JsonResponse
    {
        $data = $request->validated();

        // (v1.6) الفاتورة ذات الخطة النشطة تُحصَّل عبر أقساط الخطة فقط.
        if ($invoice->installmentPlan && $invoice->installmentPlan->status === 'active') {
            return $this->error(
                'has_active_installment_plan',
                'هذه الفاتورة لها خطة تقسيط نشطة ('.$invoice->installmentPlan->number.') — التحصيل يكون عبر أقساط الخطة فقط.',
                'This invoice has an active installment plan — collect via the plan installments only.',
                422,
            );
        }

        try {
            $payment = $service->recordPayment(
                $invoice,
                (float) $data['amount'],
                $data['method'],
                $data['reference'] ?? null,
            );
        } catch (InvalidArgumentException $e) {
            return $this->error('invalid_payment', $e->getMessage(), 'The payment is invalid.', 422);
        }

        $invoice->load(['customer', 'lines.product', 'payments']);

        return $this->ok([
            'invoice' => $this->resource($invoice, true),
            'payment' => [
                'id' => $payment->id,
                'date' => $payment->date,
                'amount' => (float) $payment->amount,
                'method' => $payment->method,
                'reference' => $payment->reference,
            ],
        ], 201);
    }

    /** نفس تنظيف سطور نموذج الويب (`SalesController::cleanLines`). */
    protected function cleanLines(array $lines): array
    {
        $clean = [];

        foreach ($lines as $line) {
            if (empty(trim((string) ($line['description'] ?? '')))) {
                continue;
            }

            $clean[] = [
                'description' => trim($line['description']),
                'product_id' => ! empty($line['product_id']) ? (int) $line['product_id'] : null,
                'quantity' => (int) ($line['quantity'] ?? 1),
                'unit_price' => isset($line['unit_price']) && $line['unit_price'] !== '' ? (float) $line['unit_price'] : null,
                'discount_percent' => isset($line['discount_percent']) && $line['discount_percent'] !== '' ? (float) $line['discount_percent'] : null,
                'vat_rate' => (float) ($line['vat_rate'] ?? 15),
            ];
        }

        return $clean;
    }

    public static function resource(Invoice $invoice, bool $detailed = false): array
    {
        $data = [
            'id' => $invoice->id,
            'number' => $invoice->number,
            'customer_id' => $invoice->customer_id,
            'customer_name' => $invoice->customer?->name,
            'quotation_id' => $invoice->quotation_id,
            'date' => $invoice->date?->format('Y-m-d'),
            'due_date' => $invoice->due_date?->format('Y-m-d'),
            'subtotal' => (float) $invoice->subtotal,
            'discount_amount' => (float) $invoice->discount_amount,
            'vat_amount' => (float) $invoice->vat_amount,
            'total' => (float) $invoice->total,
            'paid_amount' => (float) $invoice->paid_amount,
            'returned_amount' => (float) $invoice->returned_amount,
            'remaining' => round($invoice->remaining(), 2),
            'status' => $invoice->status,
            'source' => $invoice->source,
            'has_zatca_qr' => $invoice->zatca_qr !== null,
            'notes' => $invoice->notes,
            'lines_count' => $invoice->lines_count ?? $invoice->lines()->count(),
            'created_at' => $invoice->created_at?->toIso8601String(),
            'updated_at' => $invoice->updated_at?->toIso8601String(),
        ];

        if ($detailed) {
            $data['lines'] = $invoice->lines->map(fn ($line) => [
                'id' => $line->id,
                'product_id' => $line->product_id,
                'product_name' => $line->product?->name,
                'description' => $line->description,
                'quantity' => (int) $line->quantity,
                'unit_price' => (float) $line->unit_price,
                'vat_rate' => (float) $line->vat_rate,
                'discount_percent' => (float) $line->discount_percent,
                'discount_amount' => (float) $line->discount_amount,
                'line_total' => (float) $line->line_total,
            ])->values()->all();

            $data['payments'] = $invoice->payments->map(fn ($p) => [
                'id' => $p->id,
                'date' => $p->date,
                'amount' => (float) $p->amount,
                'method' => $p->method,
                'reference' => $p->reference,
            ])->values()->all();
        }

        return $data;
    }
}
