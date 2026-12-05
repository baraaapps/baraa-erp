<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Models\PurchaseReturn;
use App\Models\SalesReturn;
use App\Models\SupplierBill;
use App\Services\ReturnService;
use Illuminate\Http\Request;
use InvalidArgumentException;

class ReturnsController extends Controller
{
    /* ================= مرتجعات المبيعات (إشعارات دائنة) ================= */

    public function salesReturns()
    {
        $returns = SalesReturn::with(['invoice', 'customer'])
            ->orderByDesc('date')->orderByDesc('id')->get();

        return view('sales.returns', compact('returns'));
    }

    public function salesReturnsCreate(Request $request)
    {
        $invoice = null;
        if ($request->filled('invoice_id')) {
            $invoice = Invoice::with(['customer', 'lines.product'])
                ->find($request->integer('invoice_id'));
        }

        $invoices = Invoice::with('customer')
            ->whereIn('status', ['issued', 'partially_paid', 'paid', 'overdue'])
            ->orderByDesc('date')->orderByDesc('id')->get();

        return view('sales.return_form', compact('invoice', 'invoices'));
    }

    public function salesReturnsStore(Request $request, ReturnService $service)
    {
        $data = $request->validate([
            'invoice_id' => 'required|exists:invoices,id',
            'date' => 'required|date',
            'notes' => 'nullable|string',
            'lines' => 'required|array|min:1',
            'lines.*.invoice_line_id' => 'required|integer',
            'lines.*.quantity' => 'required|integer|min:0',
        ]);

        $invoice = Invoice::findOrFail($data['invoice_id']);

        // السطور الصفرية تُسقط هنا؛ الباقي يتحقق منه ReturnService.
        $lines = array_values(array_filter(
            array_map(fn ($line) => [
                'invoice_line_id' => (int) $line['invoice_line_id'],
                'quantity' => (int) $line['quantity'],
            ], $data['lines']),
            fn ($line) => $line['quantity'] > 0
        ));

        if (empty($lines)) {
            return back()->withInput()->withErrors('أضف بندًا واحدًا على الأقل للمرتجع.');
        }

        try {
            $return = $service->createSalesReturn($invoice, $lines, $data['date'], $data['notes'] ?? null);
        } catch (InvalidArgumentException $e) {
            return back()->withInput()->withErrors($e->getMessage());
        }

        return redirect()->route('sales.returns.show', $return)
            ->with('success', 'تم إنشاء مرتجع المبيعات '.$return->number.' وإعادة الكميات للمخزون وترحيل القيد العكسي.');
    }

    public function salesReturnsShow(SalesReturn $salesReturn)
    {
        $salesReturn->load(['invoice.customer', 'customer', 'lines.product']);

        return view('sales.return_show', ['return' => $salesReturn]);
    }

    /* ================= مرتجعات المشتريات (إشعارات مدينة) ================= */

    public function purchaseReturns()
    {
        $returns = PurchaseReturn::with(['bill', 'supplier'])
            ->orderByDesc('date')->orderByDesc('id')->get();

        return view('purchases.returns', compact('returns'));
    }

    public function purchaseReturnsCreate(Request $request)
    {
        $bill = null;
        if ($request->filled('supplier_bill_id')) {
            $bill = SupplierBill::with(['supplier', 'lines.product'])
                ->find($request->integer('supplier_bill_id'));
        }

        $bills = SupplierBill::with('supplier')
            ->whereIn('status', ['issued', 'partially_paid', 'paid'])
            ->orderByDesc('date')->orderByDesc('id')->get();

        return view('purchases.return_form', compact('bill', 'bills'));
    }

    public function purchaseReturnsStore(Request $request, ReturnService $service)
    {
        $data = $request->validate([
            'supplier_bill_id' => 'required|exists:supplier_bills,id',
            'date' => 'required|date',
            'notes' => 'nullable|string',
            'lines' => 'required|array|min:1',
            'lines.*.bill_line_id' => 'required|integer',
            'lines.*.quantity' => 'required|integer|min:0',
        ]);

        $bill = SupplierBill::findOrFail($data['supplier_bill_id']);

        // السطور الصفرية تُسقط هنا؛ الباقي يتحقق منه ReturnService.
        $lines = array_values(array_filter(
            array_map(fn ($line) => [
                'bill_line_id' => (int) $line['bill_line_id'],
                'quantity' => (int) $line['quantity'],
            ], $data['lines']),
            fn ($line) => $line['quantity'] > 0
        ));

        if (empty($lines)) {
            return back()->withInput()->withErrors('أضف بندًا واحدًا على الأقل للمرتجع.');
        }

        try {
            $return = $service->createPurchaseReturn($bill, $lines, $data['date'], $data['notes'] ?? null);
        } catch (InvalidArgumentException $e) {
            return back()->withInput()->withErrors($e->getMessage());
        }

        return redirect()->route('purchases.returns.show', $return)
            ->with('success', 'تم إنشاء مرتجع المشتريات '.$return->number.' وإخراج الكميات من المخزون وترحيل القيد العكسي.');
    }

    public function purchaseReturnsShow(PurchaseReturn $purchaseReturn)
    {
        $purchaseReturn->load(['bill.supplier', 'supplier', 'lines.product']);

        return view('purchases.return_show', ['return' => $purchaseReturn]);
    }
}
