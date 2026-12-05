<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\Invoice;
use App\Services\PosService;
use App\Services\StockService;
use Illuminate\Http\Request;
use InvalidArgumentException;

class PosController extends Controller
{
    /** شاشة نقاط البيع: المنتجات + العملاء + ملخص اليوم. */
    public function index(PosService $pos, StockService $stock)
    {
        $products = $pos->searchProducts('', 100)->map(function ($product) use ($stock) {
            $product->available_stock = $stock->currentStock($product->id, 1);

            return $product;
        });
        $customers = Customer::where('is_active', true)->orderBy('name')->get();
        $summary = $pos->dailySummary();
        $promotions = app(\App\Services\PricingService::class)->activePromotions();

        return view('pos.index', compact('products', 'customers', 'summary', 'promotions'));
    }

    /** بحث المنتجات بالاسم أو SKU أو الباركود (JSON لقارئ الباركود والبحث السريع). */
    public function search(Request $request, PosService $pos, StockService $stock)
    {
        $products = $pos->searchProducts((string) $request->query('q', ''))->map(function ($product) use ($stock) {
            return [
                'id' => $product->id,
                'name' => $product->name,
                'sku' => $product->sku,
                'barcode' => $product->barcode,
                'sale_price' => (float) $product->sale_price,
                'vat_rate' => (float) $product->vat_rate,
                'stock' => $stock->currentStock($product->id, 1),
            ];
        });

        return response()->json($products->values());
    }

    /** إتمام البيع: إنشاء فاتورة نقاط بيع مدفوعة ثم الانتقال للإيصال. */
    public function complete(Request $request, PosService $pos)
    {
        $data = $request->validate([
            'customer_id' => 'nullable|exists:customers,id',
            'method' => 'required|in:cash,card',
            'tendered' => 'nullable|numeric|min:0',
            'lines' => 'required|array|min:1',
            'lines.*.product_id' => 'required|integer',
            'lines.*.quantity' => 'required|integer|min:1',
        ]);

        try {
            $invoice = $pos->completeSale(
                $data['lines'],
                $data['customer_id'] ?? null,
                $data['method'],
                (float) ($data['tendered'] ?? 0)
            );
        } catch (InvalidArgumentException $e) {
            return back()->withInput()->withErrors($e->getMessage());
        }

        return redirect()
            ->route('pos.receipt', $invoice)
            ->with('success', 'تم إتمام البيع '.$invoice->number.' بنجاح.');
    }

    /** إيصال البيع القابل للطباعة (فاتورة مبسطة ZATCA مع QR). */
    public function receipt(Invoice $invoice, PosService $pos)
    {
        if (! $invoice->isPos()) {
            return redirect()->route('sales.invoices.show', $invoice);
        }

        $invoice->load(['customer', 'lines.product', 'payments']);

        $qrSvg = '';
        if ($invoice->zatca_qr && class_exists(\App\Services\ZatcaService::class)) {
            $qrSvg = app(\App\Services\ZatcaService::class)->qrSvg($invoice->zatca_qr);
        }

        $payment = $pos->lastPayment($invoice);

        return view('pos.receipt', compact('invoice', 'qrSvg', 'payment'));
    }
}
