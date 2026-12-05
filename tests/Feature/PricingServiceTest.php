<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\DiscountRule;
use App\Models\PriceList;
use App\Models\PriceListItem;
use App\Models\Product;
use App\Models\Promotion;
use App\Services\PricingService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PricingServiceTest extends TestCase
{
    use RefreshDatabase;

    protected PricingService $pricing;

    protected Product $laptop;

    protected Product $mouse;

    protected Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\AccountingSeeder::class);
        $this->seed(\Database\Seeders\InventorySeeder::class);

        $this->pricing = app(PricingService::class);
        $this->laptop = Product::where('name', 'لابتوب HP 250')->firstOrFail();
        $this->mouse = Product::where('name', 'ماوس لاسلكي')->firstOrFail();
        $this->customer = Customer::create(['name' => 'شركة النور للتجارة', 'city' => 'الرياض']);
    }

    protected function makeList(array $prices): PriceList
    {
        $list = PriceList::create(['name' => 'أسعار الجملة']);
        foreach ($prices as $productId => $price) {
            PriceListItem::create(['price_list_id' => $list->id, 'product_id' => $productId, 'price' => $price]);
        }

        return $list;
    }

    public function test_price_list_price_used_for_customer(): void
    {
        $list = $this->makeList([$this->laptop->id => 2700, $this->mouse->id => 65]);
        $this->customer->price_list_id = $list->id;
        $this->customer->save();

        $this->assertSame(2700.0, $this->pricing->listPriceFor($this->laptop, $this->customer));
        $this->assertSame(65.0, $this->pricing->listPriceFor($this->mouse, $this->customer));
    }

    public function test_fallback_to_standard_price_without_list_or_missing_item(): void
    {
        // عميل بلا قائمة.
        $this->assertSame(2999.0, $this->pricing->listPriceFor($this->laptop, $this->customer));

        // عميل بقائمة لا تشمل المنتج.
        $list = $this->makeList([$this->mouse->id => 65]);
        $this->customer->price_list_id = $list->id;
        $this->customer->save();
        $this->assertSame(2999.0, $this->pricing->listPriceFor($this->laptop, $this->customer));
        $this->assertSame(65.0, $this->pricing->listPriceFor($this->mouse, $this->customer));

        // عميل null.
        $this->assertSame(79.0, $this->pricing->listPriceFor($this->mouse, null));
    }

    public function test_inactive_price_list_is_ignored(): void
    {
        $list = $this->makeList([$this->laptop->id => 2700]);
        $list->is_active = false;
        $list->save();
        $this->customer->price_list_id = $list->id;
        $this->customer->save();

        $this->assertNull($this->pricing->priceListForCustomer($this->customer));
        $this->assertSame(2999.0, $this->pricing->listPriceFor($this->laptop, $this->customer));
    }

    public function test_best_rule_wins_and_no_stacking(): void
    {
        DiscountRule::create([
            'name' => 'خصم العميل 5%', 'type' => 'customer_percent',
            'customer_id' => $this->customer->id, 'percent' => 5,
        ]);
        DiscountRule::create([
            'name' => 'شريحة الماوس 10%', 'type' => 'quantity_tier',
            'product_id' => $this->mouse->id, 'min_quantity' => 10, 'percent' => 10,
        ]);

        // الكمية 10: الشريحة 10% تفوز على خصم العميل 5% — ولا يُجمعان.
        $best = $this->pricing->bestDiscount($this->customer, $this->mouse, 10);
        $this->assertSame(10.0, $best['percent']);
        $this->assertSame('quantity_tier', $best['source']);

        $line = $this->pricing->resolveLine($this->customer, [
            'description' => 'ماوس لاسلكي', 'product_id' => $this->mouse->id,
            'quantity' => 10, 'unit_price' => 79, 'vat_rate' => 15,
        ]);
        $this->assertSame(10.0, $line['discount_percent']);
        $this->assertSame(79.00, $line['discount_amount']); // 790 × 10% فقط
        $this->assertSame(711.00, $line['line_total']);
    }

    public function test_quantity_tier_threshold(): void
    {
        DiscountRule::create([
            'name' => 'شريحة الماوس 5%', 'type' => 'quantity_tier',
            'product_id' => $this->mouse->id, 'min_quantity' => 10, 'percent' => 5,
        ]);

        $this->assertSame(0.0, $this->pricing->bestDiscount($this->customer, $this->mouse, 9)['percent']);
        $this->assertSame(5.0, $this->pricing->bestDiscount($this->customer, $this->mouse, 10)['percent']);
        $this->assertSame(5.0, $this->pricing->bestDiscount($this->customer, $this->mouse, 50)['percent']);
        // الشريحة مقيدة بالمنتج: اللابتوب لا يستفيد منها.
        $this->assertSame(0.0, $this->pricing->bestDiscount($this->customer, $this->laptop, 10)['percent']);
    }

    public function test_quantity_tier_for_all_products(): void
    {
        DiscountRule::create([
            'name' => 'شريحة عامة 7%', 'type' => 'quantity_tier',
            'product_id' => null, 'min_quantity' => 20, 'percent' => 7,
        ]);

        $this->assertSame(7.0, $this->pricing->bestDiscount($this->customer, $this->laptop, 20)['percent']);
        $this->assertSame(7.0, $this->pricing->bestDiscount($this->customer, $this->mouse, 20)['percent']);
        $this->assertSame(0.0, $this->pricing->bestDiscount($this->customer, $this->mouse, 19)['percent']);
    }

    public function test_promotion_active_only_within_dates(): void
    {
        Promotion::create([
            'name' => 'خصم ديسمبر', 'percent' => 10,
            'start_date' => '2026-12-01', 'end_date' => '2026-12-31', 'product_id' => null,
        ]);

        $this->assertSame(10.0, $this->pricing->bestDiscount($this->customer, $this->mouse, 1, null, Carbon::parse('2026-12-01'))['percent']);
        $this->assertSame(10.0, $this->pricing->bestDiscount($this->customer, $this->mouse, 1, null, Carbon::parse('2026-12-31'))['percent']);
        $this->assertSame(0.0, $this->pricing->bestDiscount($this->customer, $this->mouse, 1, null, Carbon::parse('2026-11-30'))['percent']);
        $this->assertSame(0.0, $this->pricing->bestDiscount($this->customer, $this->mouse, 1, null, Carbon::parse('2027-01-01'))['percent']);
    }

    public function test_inactive_promotion_is_ignored(): void
    {
        Promotion::create([
            'name' => 'عرض متوقف', 'percent' => 50,
            'start_date' => '2026-12-01', 'end_date' => '2026-12-31',
            'product_id' => null, 'is_active' => false,
        ]);

        $this->assertSame(0.0, $this->pricing->bestDiscount($this->customer, $this->mouse, 1, null, Carbon::parse('2026-12-05'))['percent']);
        $this->assertTrue($this->pricing->activePromotions(Carbon::parse('2026-12-05'))->isEmpty());
    }

    public function test_promotion_scoped_to_product_only(): void
    {
        Promotion::create([
            'name' => 'خصم الشاشات', 'percent' => 15,
            'start_date' => '2026-12-01', 'end_date' => '2026-12-31',
            'product_id' => $this->mouse->id,
        ]);
        $date = Carbon::parse('2026-12-05');

        $this->assertSame(15.0, $this->pricing->bestDiscount($this->customer, $this->mouse, 1, null, $date)['percent']);
        $this->assertSame(0.0, $this->pricing->bestDiscount($this->customer, $this->laptop, 1, null, $date)['percent']);
    }

    public function test_tie_break_promotion_beats_rule_at_same_percent(): void
    {
        DiscountRule::create([
            'name' => 'خصم العميل 10%', 'type' => 'customer_percent',
            'customer_id' => $this->customer->id, 'percent' => 10,
        ]);
        Promotion::create([
            'name' => 'عرض 10%', 'percent' => 10,
            'start_date' => '2026-12-01', 'end_date' => '2026-12-31', 'product_id' => null,
        ]);

        $best = $this->pricing->bestDiscount($this->customer, $this->mouse, 1, null, Carbon::parse('2026-12-05'));
        $this->assertSame(10.0, $best['percent']);
        $this->assertSame('promotion', $best['source']);
    }

    public function test_manual_discount_competes_with_automatic_rules(): void
    {
        DiscountRule::create([
            'name' => 'خصم العميل 10%', 'type' => 'customer_percent',
            'customer_id' => $this->customer->id, 'percent' => 10,
        ]);

        // يدوي 20% يفوز على التلقائي 10%.
        $best = $this->pricing->bestDiscount($this->customer, $this->mouse, 1, 20);
        $this->assertSame(20.0, $best['percent']);
        $this->assertSame('manual', $best['source']);

        // يدوي 5% يخسر أمام التلقائي 10%.
        $best = $this->pricing->bestDiscount($this->customer, $this->mouse, 1, 5);
        $this->assertSame(10.0, $best['percent']);
        $this->assertSame('customer_percent', $best['source']);
    }

    public function test_price_list_percent_rule(): void
    {
        $list = $this->makeList([$this->laptop->id => 2700]);
        DiscountRule::create([
            'name' => 'خصم قائمة الجملة 8%', 'type' => 'price_list_percent',
            'price_list_id' => $list->id, 'percent' => 8,
        ]);

        // عميل بلا القائمة لا يستفيد.
        $this->assertSame(0.0, $this->pricing->bestDiscount($this->customer, $this->laptop, 1)['percent']);

        $this->customer->price_list_id = $list->id;
        $this->customer->save();
        $best = $this->pricing->bestDiscount($this->customer->fresh(), $this->laptop, 1);
        $this->assertSame(8.0, $best['percent']);
        $this->assertSame('price_list_percent', $best['source']);
    }

    public function test_resolve_line_defaults_unit_price_from_list_and_keeps_manual_price(): void
    {
        $list = $this->makeList([$this->laptop->id => 2700]);
        $this->customer->price_list_id = $list->id;
        $this->customer->save();

        // سعر فارغ → سعر القائمة.
        $line = $this->pricing->resolveLine($this->customer, [
            'description' => 'لابتوب HP 250', 'product_id' => $this->laptop->id,
            'quantity' => 1, 'unit_price' => null, 'vat_rate' => 15,
        ]);
        $this->assertSame(2700.0, $line['unit_price']);
        $this->assertSame(2700.00, $line['line_total']);

        // سعر مدخل يدويًا يُحترم.
        $line = $this->pricing->resolveLine($this->customer, [
            'description' => 'لابتوب HP 250', 'product_id' => $this->laptop->id,
            'quantity' => 1, 'unit_price' => 2800, 'vat_rate' => 15,
        ]);
        $this->assertSame(2800.0, $line['unit_price']);
    }
}
