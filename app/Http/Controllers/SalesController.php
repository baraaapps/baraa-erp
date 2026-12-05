<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Quotation;
use App\Services\InvoiceService;
use Illuminate\Http\Request;
use InvalidArgumentException;

class SalesController extends Controller
{
    /* ================= العملاء ================= */

    public function customers()
    {
        $customers = Customer::withCount('invoices')->orderBy('name')->get();

        return view('sales.customers', compact('customers'));
    }

    public function customersCreate()
    {
        return view('sales.customer_form');
    }

    public function customersStore(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'phone' => 'nullable|string|max:50',
            'email' => 'nullable|email|max:255',
            'city' => 'nullable|string|max:100',
            'vat_number' => 'nullable|string|max:50',
            'is_active' => 'nullable|boolean',
        ]);

        $data['is_active'] = $request->boolean('is_active', true);

        Customer::create($data);

        return redirect()->route('sales.customers')->with('success', 'تم إضافة العميل بنجاح.');
    }

    /* ================= عروض الأسعار ================= */

    public function quotations()
    {
        $quotations = Quotation::with('customer')->orderByDesc('date')->orderByDesc('id')->get();

        return view('sales.quotations', compact('quotations'));
    }

    public function quotationsCreate()
    {
        $customers = Customer::where('is_active', true)->orderBy('name')->get();
        $products = $this->products();

        return view('sales.quotation_form', compact('customers', 'products'));
    }

    public function quotationsStore(Request $request, InvoiceService $service)
    {
        $data = $request->validate([
            'customer_id' => 'required|exists:customers,id',
            'date' => 'required|date',
            'valid_until' => 'nullable|date',
            'notes' => 'nullable|string',
            'lines' => 'required|array|min:1',
            'lines.*.description' => 'required|string|max:255',
            'lines.*.product_id' => 'nullable|integer',
            'lines.*.quantity' => 'required|integer|min:1',
            'lines.*.unit_price' => 'required|numeric|min:0',
            'lines.*.vat_rate' => 'nullable|numeric|min:0|max:100',
        ]);

        $lines = $this->cleanLines($data['lines']);
        if (empty($lines)) {
            return back()->withInput()->withErrors('أضف بنداً واحداً على الأقل.');
        }
        $totals = $service->totals($lines);

        $quotation = Quotation::create([
            'number' => $service->nextQuotationNumber(),
            'customer_id' => $data['customer_id'],
            'date' => $data['date'],
            'valid_until' => $data['valid_until'] ?? null,
            'subtotal' => $totals['subtotal'],
            'vat_amount' => $totals['vat'],
            'total' => $totals['total'],
            'status' => 'draft',
            'notes' => $data['notes'] ?? null,
        ]);

        foreach ($lines as $line) {
            $quotation->lines()->create([
                'product_id' => $line['product_id'] ?? null,
                'description' => $line['description'],
                'quantity' => $line['quantity'],
                'unit_price' => $line['unit_price'],
                'vat_rate' => $line['vat_rate'] ?? 15,
            ]);
        }

        return redirect()->route('sales.quotations.show', $quotation)->with('success', 'تم إنشاء عرض السعر '.$quotation->number.'.');
    }

    public function quotationsShow(Quotation $quotation)
    {
        $quotation->load(['customer', 'lines.product']);

        return view('sales.quotation_show', compact('quotation'));
    }

    public function quotationsAccept(Quotation $quotation)
    {
        if (in_array($quotation->status, ['draft', 'sent'], true)) {
            $quotation->status = 'accepted';
            $quotation->save();

            return redirect()->route('sales.quotations.show', $quotation)->with('success', 'تم قبول عرض السعر '.$quotation->number.'.');
        }

        return redirect()->route('sales.quotations.show', $quotation)->with('success', 'عرض السعر في حالة «'.$this->quotationStatusLabel($quotation->status).'» ولا يمكن قبوله.');
    }

    /* ================= الفواتير ================= */

    public function invoices(Request $request)
    {
        // (v1.5) تصفية حسب المصدر: pos = مبيعات نقاط البيع فقط.
        $source = $request->query('source');
        $query = Invoice::with('customer')->orderByDesc('date')->orderByDesc('id');
        if (in_array($source, ['pos', 'regular'], true)) {
            $query->where('source', $source);
        } else {
            $source = null;
        }

        $invoices = $query->get();

        return view('sales.invoices', compact('invoices', 'source'));
    }

    public function invoicesCreate(Request $request)
    {
        $customers = Customer::where('is_active', true)->orderBy('name')->get();
        $quotations = Quotation::where('status', 'accepted')->orderByDesc('date')->get();
        $products = $this->products();
        $prefill = null;

        if ($request->filled('quotation_id')) {
            $prefill = Quotation::with('lines')->find($request->integer('quotation_id'));
        }

        return view('sales.invoice_form', compact('customers', 'quotations', 'products', 'prefill'));
    }

    public function invoicesStore(Request $request, InvoiceService $service)
    {
        $data = $request->validate([
            'customer_id' => 'required|exists:customers,id',
            'quotation_id' => 'nullable|exists:quotations,id',
            'date' => 'required|date',
            'due_date' => 'nullable|date',
            'notes' => 'nullable|string',
            'lines' => 'required|array|min:1',
            'lines.*.description' => 'required|string|max:255',
            'lines.*.product_id' => 'nullable|integer',
            'lines.*.quantity' => 'required|integer|min:1',
            'lines.*.unit_price' => 'required|numeric|min:0',
            'lines.*.vat_rate' => 'nullable|numeric|min:0|max:100',
        ]);

        $lines = $this->cleanLines($data['lines']);
        if (empty($lines)) {
            return back()->withInput()->withErrors('أضف بنداً واحداً على الأقل.');
        }
        $totals = $service->totals($lines);

        $invoice = Invoice::create([
            'number' => $service->nextNumber(),
            'customer_id' => $data['customer_id'],
            'quotation_id' => $data['quotation_id'] ?? null,
            'date' => $data['date'],
            'due_date' => $data['due_date'] ?? null,
            'subtotal' => $totals['subtotal'],
            'vat_amount' => $totals['vat'],
            'total' => $totals['total'],
            'paid_amount' => 0,
            'status' => 'draft',
            'notes' => $data['notes'] ?? null,
        ]);

        foreach ($lines as $line) {
            $invoice->lines()->create([
                'product_id' => $line['product_id'] ?? null,
                'description' => $line['description'],
                'quantity' => $line['quantity'],
                'unit_price' => $line['unit_price'],
                'vat_rate' => $line['vat_rate'] ?? 15,
                'line_total' => round($line['quantity'] * $line['unit_price'], 2),
            ]);
        }

        return redirect()->route('sales.invoices.show', $invoice)->with('success', 'تم إنشاء الفاتورة '.$invoice->number.' كمسودة.');
    }

    public function invoicesShow(Invoice $invoice)
    {
        $invoice->load(['customer', 'quotation', 'lines.product', 'payments', 'returns.lines', 'installmentPlan.installments.payment']);

        // رمز QR من ZATCA إن وُجدت الخدمة والفاتورة مصدرة
        $qrSvg = '';
        if ($invoice->zatca_qr && class_exists(\App\Services\ZatcaService::class)) {
            $qrSvg = app(\App\Services\ZatcaService::class)->qrSvg($invoice->zatca_qr);
        }

        return view('sales.invoice_show', compact('invoice', 'qrSvg'));
    }

    public function invoicesIssue(Invoice $invoice, InvoiceService $service)
    {
        try {
            $service->issue($invoice);
        } catch (InvalidArgumentException $e) {
            return redirect()->route('sales.invoices.show', $invoice)->withErrors($e->getMessage());
        }

        return redirect()->route('sales.invoices.show', $invoice)->with('success', 'تم إصدار الفاتورة '.$invoice->number.' وترحيل القيود وخصم المخزون.');
    }

    /* ================= الدفعات ================= */

    public function paymentsCreate(Invoice $invoice)
    {
        return view('sales.payment_form', compact('invoice'));
    }

    public function paymentsStore(Request $request, Invoice $invoice, InvoiceService $service)
    {
        $data = $request->validate([
            'amount' => 'required|numeric|min:0.01',
            'method' => 'required|in:cash,bank,transfer,mada',
            'reference' => 'nullable|string|max:255',
        ]);

        // v1.6: الفاتورة ذات الخطة النشطة تُحصَّل عبر أقساط الخطة فقط حتى
        // لا يختلّ جدول الأقساط؛ الدفعة اليدوية ستُرفض هنا.
        if ($invoice->installmentPlan && $invoice->installmentPlan->status === 'active') {
            return back()->withInput()->withErrors('هذه الفاتورة لها خطة تقسيط نشطة ('.$invoice->installmentPlan->number.') — التحصيل يكون عبر أقساط الخطة فقط.');
        }

        try {
            $service->recordPayment($invoice, (float) $data['amount'], $data['method'], $data['reference'] ?? null);
        } catch (InvalidArgumentException $e) {
            return back()->withInput()->withErrors($e->getMessage());
        }

        return redirect()->route('sales.invoices.show', $invoice)->with('success', 'تم تسجيل الدفعة بنجاح.');
    }

    /* ================= مساعدات ================= */

    /** سطور المنتجات إن وُجدت وحدة المخزون، وإلا مجموعة فارغة. */
    protected function products()
    {
        if (! class_exists(\App\Models\Product::class)) {
            return collect();
        }

        return \App\Models\Product::where('is_active', true)->orderBy('name')->get();
    }

    /** إسقاط السطور الفارغة وتطبيع القيم. */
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
                'unit_price' => (float) ($line['unit_price'] ?? 0),
                'vat_rate' => (float) ($line['vat_rate'] ?? 15),
            ];
        }

        return $clean;
    }

    public static function quotationStatusLabel(string $status): string
    {
        return [
            'draft' => 'مسودة',
            'sent' => 'مرسلة',
            'accepted' => 'مقبولة',
            'rejected' => 'مرفوضة',
        ][$status] ?? $status;
    }

    public static function invoiceStatusLabel(string $status): string
    {
        return [
            'draft' => 'مسودة',
            'issued' => 'مصدرة',
            'partially_paid' => 'مدفوعة جزئياً',
            'paid' => 'مدفوعة',
            'overdue' => 'متأخرة',
        ][$status] ?? $status;
    }

    public static function invoiceStatusBadge(string $status): string
    {
        return [
            'draft' => 'badge-gray',
            'issued' => 'badge-blue',
            'partially_paid' => 'badge-amber',
            'paid' => 'badge-green',
            'overdue' => 'badge-red',
        ][$status] ?? 'badge-gray';
    }

    public static function quotationStatusBadge(string $status): string
    {
        return [
            'draft' => 'badge-gray',
            'sent' => 'badge-blue',
            'accepted' => 'badge-green',
            'rejected' => 'badge-red',
        ][$status] ?? 'badge-gray';
    }
}
