<?php

namespace Database\Seeders;

use App\Models\Customer;
use App\Models\DiscountRule;
use App\Models\PriceList;
use App\Models\PriceListItem;
use App\Models\Product;
use App\Models\Promotion;
use Illuminate\Database\Seeder;

/**
 * قوائم الأسعار والخصومات والعروض الترويجية (v1.7).
 * تُزرع بعد كل الوحدات حتى لا تؤثر قواعد الخصم في فواتير الـ seeders
 * السابقة (التي أُنشئت بأسعارها القياسية).
 */
class PricingSeeder extends Seeder
{
    public function run(): void
    {
        if (PriceList::count() > 0) {
            return;
        }

        $products = Product::where('is_active', true)->get()->keyBy('name');
        $p = fn (string $name) => $products->get($name);

        // قائمة أسعار الجملة.
        $wholesale = PriceList::create([
            'name' => 'أسعار الجملة',
            'description' => 'أسعار خاصة لعملاء الجملة — تُطبَّق تلقائيًا على فواتيرهم.',
        ]);
        $wholesalePrices = [
            'لابتوب HP 250' => 2700,
            'شاشة سامسونج 24' => 580,
            'طابعة HP LaserJet' => 850,
            'كرسي مكتب' => 400,
            'مكيف سبيلت 18000' => 1750,
            'ثلاجة صغيرة' => 990,
            'ماوس لاسلكي' => 65,
            'لوحة مفاتيح' => 110,
        ];
        foreach ($wholesalePrices as $name => $price) {
            if ($p($name)) {
                PriceListItem::create(['price_list_id' => $wholesale->id, 'product_id' => $p($name)->id, 'price' => $price]);
            }
        }

        // قائمة أسعار كبار العملاء.
        $vip = PriceList::create([
            'name' => 'أسعار كبار العملاء',
            'description' => 'أسعار تفضيلية لكبار العملاء.',
        ]);
        $vipPrices = [
            'لابتوب HP 250' => 2600,
            'شاشة سامسونج 24' => 560,
            'طابعة HP LaserJet' => 880,
            'كرسي مكتب' => 410,
            'ماوس لاسلكي' => 70,
            'لوحة مفاتيح' => 115,
        ];
        foreach ($vipPrices as $name => $price) {
            if ($p($name)) {
                PriceListItem::create(['price_list_id' => $vip->id, 'product_id' => $p($name)->id, 'price' => $price]);
            }
        }

        // إسناد قائمة الجملة لشركة النور للتجارة.
        $noor = Customer::where('name', 'شركة النور للتجارة')->first();
        if ($noor) {
            $noor->price_list_id = $wholesale->id;
            $noor->save();
        }

        // قاعدة: خصم 5% لمؤسسة الأفق على كل فواتيرها.
        $ofuq = Customer::where('name', 'مؤسسة الأفق')->first();
        if ($ofuq) {
            DiscountRule::create([
                'name' => 'خصم مؤسسة الأفق 5%',
                'type' => 'customer_percent',
                'customer_id' => $ofuq->id,
                'percent' => 5,
            ]);
        }

        // قاعدة: خصم 5% عند شراء 10 وحدات فأكثر من الماوس اللاسلكي.
        if ($p('ماوس لاسلكي')) {
            DiscountRule::create([
                'name' => 'خصم كمية الماوس — 5% من 10 وحدات',
                'type' => 'quantity_tier',
                'product_id' => $p('ماوس لاسلكي')->id,
                'min_quantity' => 10,
                'percent' => 5,
            ]);
        }

        // قاعدة: خصم 3% عند شراء 5 لابتوبات فأكثر.
        if ($p('لابتوب HP 250')) {
            DiscountRule::create([
                'name' => 'خصم كمية اللابتوب — 3% من 5 وحدات',
                'type' => 'quantity_tier',
                'product_id' => $p('لابتوب HP 250')->id,
                'min_quantity' => 5,
                'percent' => 3,
            ]);
        }

        // عرض ترويجي: خصم ديسمبر 10% على كل المنتجات.
        Promotion::create([
            'name' => 'خصم ديسمبر 10%',
            'percent' => 10,
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-31',
            'product_id' => null,
        ]);

        // عرض ترويجي: خصم 15% على الشاشات حتى منتصف ديسمبر.
        if ($p('شاشة سامسونج 24')) {
            Promotion::create([
                'name' => 'خصم الشاشات 15%',
                'percent' => 15,
                'start_date' => '2026-12-01',
                'end_date' => '2026-12-15',
                'product_id' => $p('شاشة سامسونج 24')->id,
            ]);
        }
    }
}
