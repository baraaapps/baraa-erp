<?php

namespace App\Http\Controllers;

use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\SupplierBill;
use App\Services\PurchaseService;
use Illuminate\Http\Request;
use InvalidArgumentException;

class PurchasesController extends Controller
{
    // ---------- Suppliers ----------

    public function suppliers()
    {
        $suppliers = Supplier::withCount(['purchaseOrders', 'bills'])->orderBy('name')->get();

        return view('purchases.suppliers', compact('suppliers'));
    }

    public function suppliersCreate()
    {
        return view('purchases.supplier_form');
    }

    public function suppliersStore(Request $request)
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

        Supplier::create($data);

        return redirect()->route('purchases.suppliers')->with('success', 'تم إضافة المورد بنجاح.');
    }

    // ---------- Purchase orders ----------

    public function orders()
    {
        $orders = PurchaseOrder::with('supplier')->latest()->get();

        return view('purchases.orders', compact('orders'));
    }

    public function ordersCreate()
    {
        $suppliers = Supplier::where('is_active', true)->orderBy('name')->get();
        $products = class_exists(\App\Models\Product::class)
            ? \App\Models\Product::where('is_active', true)->orderBy('name')->get()
            : collect();

        return view('purchases.order_form', compact('suppliers', 'products'));
    }

    public function ordersStore(Request $request, PurchaseService $service)
    {
        $request->validate([
            'supplier_id' => 'required|exists:suppliers,id',
            'date' => 'required|date',
            'expected_date' => 'nullable|date',
            'notes' => 'nullable|string',
            'description' => 'required|array|min:1',
            'description.*' => 'nullable|string|max:255',
            'quantity' => 'required|array',
            'quantity.*' => 'nullable|integer|min:1',
            'unit_price' => 'required|array',
            'unit_price.*' => 'nullable|numeric|min:0',
            'product_id' => 'nullable|array',
            'product_id.*' => 'nullable|integer',
        ]);

        $lines = $this->parseLines($request);
        if (empty($lines)) {
            return back()->withInput()->withErrors(['lines' => 'أضف بنداً واحداً على الأقل لأمر الشراء.']);
        }

        $totals = $service->totals($lines);

        $order = PurchaseOrder::create([
            'number' => $service->nextPoNumber(),
            'supplier_id' => $request->supplier_id,
            'date' => $request->date,
            'expected_date' => $request->expected_date,
            'subtotal' => $totals['subtotal'],
            'vat_amount' => $totals['vat'],
            'total' => $totals['total'],
            'status' => 'draft',
            'notes' => $request->notes,
        ]);

        foreach ($lines as $line) {
            $order->lines()->create($line);
        }

        return redirect()->route('purchases.orders.show', $order->id)
            ->with('success', 'تم إنشاء أمر الشراء '.$order->number.' بنجاح.');
    }

    public function ordersShow(PurchaseOrder $order)
    {
        $order->load(['supplier', 'lines', 'bills']);

        return view('purchases.order_show', compact('order'));
    }

    public function ordersToBill(PurchaseOrder $order, PurchaseService $service)
    {
        if ($order->status === 'cancelled') {
            return back()->withErrors(['bill' => 'لا يمكن تحويل أمر شراء ملغي إلى فاتورة.']);
        }

        if ($order->lines()->count() === 0) {
            return back()->withErrors(['bill' => 'لا يمكن تحويل أمر شراء بدون بنود إلى فاتورة.']);
        }

        $bill = $service->createBillFromPo($order);
        $order->update(['status' => 'received']);

        return redirect()->route('purchases.bills.show', $bill->id)
            ->with('success', 'تم إنشاء الفاتورة '.$bill->number.' من أمر الشراء '.$order->number.'.');
    }

    // ---------- Supplier bills ----------

    public function bills()
    {
        $bills = SupplierBill::with('supplier')->latest()->get();

        return view('purchases.bills', compact('bills'));
    }

    public function billsShow(SupplierBill $bill)
    {
        $bill->load(['supplier', 'lines', 'payments', 'purchaseOrder', 'returns.lines']);

        return view('purchases.bill_show', compact('bill'));
    }

    public function billsReceive(SupplierBill $bill, PurchaseService $service)
    {
        try {
            $service->receiveBill($bill);
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['receive' => $e->getMessage()]);
        }

        return redirect()->route('purchases.bills.show', $bill->id)
            ->with('success', 'تم استلام الفاتورة '.$bill->number.' وإدخال البضاعة للمخزون وترحيل القيد.');
    }

    public function paymentsCreate(SupplierBill $bill)
    {
        return view('purchases.payment_form', compact('bill'));
    }

    public function paymentsStore(Request $request, SupplierBill $bill, PurchaseService $service)
    {
        $data = $request->validate([
            'amount' => 'required|numeric|min:0.01',
            'method' => 'required|in:cash,bank,transfer',
            'reference' => 'nullable|string|max:255',
        ]);

        try {
            $service->recordPayment($bill, (float) $data['amount'], $data['method'], $data['reference'] ?? null);
        } catch (InvalidArgumentException $e) {
            return back()->withInput()->withErrors(['amount' => $e->getMessage()]);
        }

        return redirect()->route('purchases.bills.show', $bill->id)
            ->with('success', 'تم تسجيل السداد بنجاح.');
    }

    /**
     * Normalise the repeated line inputs into service-ready line arrays.
     */
    private function parseLines(Request $request): array
    {
        $lines = [];
        $descriptions = $request->input('description', []);
        $quantities = $request->input('quantity', []);
        $prices = $request->input('unit_price', []);
        $productIds = $request->input('product_id', []);

        foreach ($descriptions as $i => $description) {
            $description = trim((string) $description);
            $qty = (int) ($quantities[$i] ?? 0);
            $price = (float) ($prices[$i] ?? 0);
            $productId = $productIds[$i] ?? null;

            if ($description === '' && $qty <= 0) {
                continue;
            }

            if ($description === '' && $productId) {
                $product = class_exists(\App\Models\Product::class)
                    ? \App\Models\Product::find($productId)
                    : null;
                $description = $product ? $product->name : 'بند';
            }

            if ($description === '' || $qty <= 0) {
                continue;
            }

            $lines[] = [
                'product_id' => $productId ?: null,
                'description' => $description,
                'quantity' => $qty,
                'unit_price' => round($price, 2),
            ];
        }

        return $lines;
    }
}
