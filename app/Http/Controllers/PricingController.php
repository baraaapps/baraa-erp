<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\DiscountRule;
use App\Models\PriceList;
use App\Models\PriceListItem;
use App\Models\Product;
use App\Models\Promotion;
use App\Services\PricingService;
use Illuminate\Http\Request;

class PricingController extends Controller
{
    /* ================= قوائم الأسعار ================= */

    public function priceLists()
    {
        $lists = PriceList::withCount(['items', 'customers'])->orderBy('name')->get();

        return view('pricing.price_lists', compact('lists'));
    }

    public function priceListsCreate()
    {
        return view('pricing.price_list_form');
    }

    public function priceListsStore(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string|max:500',
            'is_active' => 'nullable|boolean',
        ]);

        $data['is_active'] = $request->boolean('is_active', true);

        $list = PriceList::create($data);

        return redirect()->route('pricing.price-lists.show', $list)->with('success', 'تم إنشاء قائمة الأسعار «'.$list->name.'».');
    }

    public function priceListsShow(PriceList $priceList)
    {
        $priceList->load(['items.product', 'customers']);
        $products = Product::where('is_active', true)->orderBy('name')->get();

        return view('pricing.price_list_show', compact('priceList', 'products'));
    }

    public function priceListItemsStore(Request $request, PriceList $priceList)
    {
        $data = $request->validate([
            'product_id' => 'required|exists:products,id',
            'price' => 'required|numeric|min:0',
        ]);

        PriceListItem::updateOrCreate(
            ['price_list_id' => $priceList->id, 'product_id' => $data['product_id']],
            ['price' => $data['price']]
        );

        return redirect()->route('pricing.price-lists.show', $priceList)->with('success', 'تم حفظ سعر المنتج في القائمة.');
    }

    public function priceListItemsDestroy(PriceList $priceList, PriceListItem $item)
    {
        $item->delete();

        return redirect()->route('pricing.price-lists.show', $priceList)->with('success', 'تم حذف سعر المنتج من القائمة.');
    }

    /* ================= قواعد الخصم ================= */

    public function discountRules()
    {
        $rules = DiscountRule::with(['customer', 'priceList', 'product'])->orderBy('type')->orderByDesc('percent')->get();
        $customers = Customer::where('is_active', true)->orderBy('name')->get();
        $lists = PriceList::where('is_active', true)->orderBy('name')->get();
        $products = Product::where('is_active', true)->orderBy('name')->get();

        return view('pricing.discount_rules', compact('rules', 'customers', 'lists', 'products'));
    }

    public function discountRulesStore(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'type' => 'required|in:customer_percent,price_list_percent,quantity_tier',
            'customer_id' => 'nullable|exists:customers,id',
            'price_list_id' => 'nullable|exists:price_lists,id',
            'product_id' => 'nullable|exists:products,id',
            'min_quantity' => 'nullable|integer|min:2',
            'percent' => 'required|numeric|min:0.01|max:100',
            'priority' => 'nullable|integer|min:0',
            'is_active' => 'nullable|boolean',
        ]);

        if ($data['type'] === 'customer_percent' && empty($data['customer_id'])) {
            return back()->withInput()->withErrors('اختر العميل لقاعدة خصم العميل.');
        }
        if ($data['type'] === 'price_list_percent' && empty($data['price_list_id'])) {
            return back()->withInput()->withErrors('اختر قائمة الأسعار لقاعدة خصم القائمة.');
        }
        if ($data['type'] === 'quantity_tier' && empty($data['min_quantity'])) {
            return back()->withInput()->withErrors('حدد الحد الأدنى للكمية لقاعدة شريحة الكمية.');
        }

        $data['is_active'] = $request->boolean('is_active', true);
        $data['priority'] = $data['priority'] ?? 0;

        DiscountRule::create($data);

        return redirect()->route('pricing.discount-rules')->with('success', 'تم إنشاء قاعدة الخصم.');
    }

    public function discountRulesDestroy(DiscountRule $rule)
    {
        $rule->delete();

        return redirect()->route('pricing.discount-rules')->with('success', 'تم حذف قاعدة الخصم.');
    }

    /* ================= العروض الترويجية ================= */

    public function promotions()
    {
        $promotions = Promotion::with('product')->orderByDesc('start_date')->get();
        $products = Product::where('is_active', true)->orderBy('name')->get();

        return view('pricing.promotions', compact('promotions', 'products'));
    }

    public function promotionsStore(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'percent' => 'required|numeric|min:0.01|max:100',
            'start_date' => 'required|date',
            'end_date' => 'required|date|after_or_equal:start_date',
            'product_id' => 'nullable|exists:products,id',
            'is_active' => 'nullable|boolean',
        ]);

        $data['is_active'] = $request->boolean('is_active', true);

        Promotion::create($data);

        return redirect()->route('pricing.promotions')->with('success', 'تم إنشاء العرض الترويجي.');
    }

    public function promotionsToggle(Promotion $promotion)
    {
        $promotion->is_active = ! $promotion->is_active;
        $promotion->save();

        return redirect()->route('pricing.promotions')->with('success', $promotion->is_active ? 'تم تفعيل العرض «'.$promotion->name.'».' : 'تم إيقاف العرض «'.$promotion->name.'».');
    }

    public function promotionsDestroy(Promotion $promotion)
    {
        $promotion->delete();

        return redirect()->route('pricing.promotions')->with('success', 'تم حذف العرض الترويجي.');
    }

    /* ================= JSON للنماذج (فاتورة / نقاط بيع) ================= */

    public function customerPrices(Customer $customer, PricingService $pricing)
    {
        return response()->json($pricing->customerPricing($customer));
    }
}
