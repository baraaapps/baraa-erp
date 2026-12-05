<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\DiscountRule;
use App\Models\PriceList;
use App\Models\Product;
use App\Models\Promotion;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;

/**
 * خدمة قوائم الأسعار والخصومات (v1.7).
 *
 * قاعدة الخصم الواحد (موثقة): على السطر الواحد يُطبَّق خصم واحد فقط —
 * الأعلى نسبةً بين كل المرشحين المنطبقين، ولا تُجمَّع الخصومات أبدًا.
 * عند تساوي النسبة يُفضَّل: العرض الترويجي، ثم شريحة الكمية، ثم خصم
 * العميل/قائمة الأسعار، ثم الخصم اليدوي، ثم الأقدم إنشاءً.
 *
 * المرشحون: خصم يدوي (يُدخل في نموذج الفاتورة) | عرض ترويجي ساري
 * (منتج محدد أو كل المنتجات) | قاعدة خصم نسبة لعميل | قاعدة خصم نسبة
 * لقائمة أسعار | قاعدة شريحة كمية (منتج محدد أو كل المنتجات، عند بلوغ
 * حد الكمية).
 */
class PricingService
{
    /** ترتيب كسر التعادل عند تساوي نسبة الخصم (الأصغر يفوز). */
    public const TIE_BREAK = [
        'promotion' => 0,
        'quantity_tier' => 1,
        'customer_percent' => 2,
        'price_list_percent' => 2,
        'manual' => 3,
    ];

    /** قائمة أسعار العميل النشطة، أو null (السعر القياسي). */
    public function priceListForCustomer(?Customer $customer): ?PriceList
    {
        if (! $customer || ! $customer->price_list_id) {
            return null;
        }

        $list = $customer->priceList;
        if (! $list || ! $list->is_active) {
            return null;
        }

        return $list;
    }

    /** سعر المنتج للعميل: سعر قائمته إن وُجد، وإلا سعر البيع القياسي. */
    public function listPriceFor(Product $product, ?Customer $customer): float
    {
        $list = $this->priceListForCustomer($customer);

        if ($list) {
            $price = $list->priceFor((int) $product->id);
            if ($price !== null) {
                return round($price, 2);
            }
        }

        return round((float) $product->sale_price, 2);
    }

    /** العروض الترويجية السارية في التاريخ المعطى (الافتراضي: اليوم). */
    public function activePromotions(?Carbon $date = null): Collection
    {
        $date = ($date ?? now())->format('Y-m-d');

        return Promotion::where('is_active', true)
            ->whereDate('start_date', '<=', $date)
            ->whereDate('end_date', '>=', $date)
            ->orderBy('start_date')
            ->get();
    }

    /**
     * أفضل خصم منفرد منطبق على سطر (عميل + منتج + كمية).
     *
     * @return array ['percent'=>float, 'source'=>string, 'source_id'=>?int, 'label'=>string]
     */
    public function bestDiscount(?Customer $customer, ?Product $product, int $quantity, ?float $manualPercent = null, ?Carbon $date = null): array
    {
        $candidates = [];
        $productId = $product ? (int) $product->id : null;

        if ($manualPercent !== null && $manualPercent > 0) {
            $candidates[] = [
                'percent' => round($manualPercent, 2),
                'source' => 'manual',
                'source_id' => null,
                'label' => 'خصم يدوي '.number_format($manualPercent, 2).'%',

            ];
        }

        // العروض الترويجية السارية (منتج محدد أو كل المنتجات).
        foreach ($this->activePromotions($date) as $promo) {
            if ($promo->product_id !== null && $promo->product_id !== $productId) {
                continue;
            }
            $candidates[] = [
                'percent' => (float) $promo->percent,
                'source' => 'promotion',
                'source_id' => $promo->id,
                'label' => 'عرض ترويجي: '.$promo->name.' '.number_format($promo->percent, 2).'%',
            ];
        }

        // قواعد الخصم النشطة.
        foreach (DiscountRule::where('is_active', true)->orderBy('id')->get() as $rule) {
            $applies = match ($rule->type) {
                'customer_percent' => $customer !== null && (int) $rule->customer_id === (int) $customer->id,
                'price_list_percent' => $customer !== null && $customer->price_list_id !== null
                    && (int) $rule->price_list_id === (int) $customer->price_list_id,
                'quantity_tier' => ($rule->product_id === null || (int) $rule->product_id === $productId)
                    && $quantity >= (int) $rule->min_quantity,
                default => false,
            };

            if (! $applies) {
                continue;
            }

            $candidates[] = [
                'percent' => (float) $rule->percent,
                'source' => $rule->type === 'quantity_tier' ? 'quantity_tier' : $rule->type,
                'source_id' => $rule->id,
                'label' => 'قاعدة خصم: '.$rule->name.' '.number_format($rule->percent, 2).'%',
            ];
        }

        if (empty($candidates)) {
            return ['percent' => 0.0, 'source' => 'none', 'source_id' => null, 'label' => ''];
        }

        // الأعلى نسبةً يفوز؛ عند التعادل يُفضَّل المصدر الأعلى أولويةً ثم الأقدم.
        usort($candidates, function ($a, $b) {
            if ($a['percent'] !== $b['percent']) {
                return $b['percent'] <=> $a['percent'];
            }
            $rankA = self::TIE_BREAK[$a['source']] ?? 9;
            $rankB = self::TIE_BREAK[$b['source']] ?? 9;
            if ($rankA !== $rankB) {
                return $rankA <=> $rankB;
            }

            return ($a['source_id'] ?? PHP_INT_MAX) <=> ($b['source_id'] ?? PHP_INT_MAX);
        });

        return $candidates[0];
    }

    /**
     * حلّ سطر واحد: سعر الوحدة من قائمة أسعار العميل إن لم يُدخل سعر،
     * وأفضل خصم منطبق (قاعدة الخصم الواحد)، ومبلغ الخصم وصافي السطر.
     *
     * @param  array{product_id?:?int, description:string, quantity:int, unit_price?:?float, vat_rate?:float, discount_percent?:?float}  $line
     * @return array{product_id:?int, description:string, quantity:int, unit_price:float, vat_rate:float, discount_percent:float, discount_amount:float, line_total:float, discount_label:string}
     */
    public function resolveLine(?Customer $customer, array $line, ?Carbon $date = null): array
    {
        $product = ! empty($line['product_id']) ? Product::find((int) $line['product_id']) : null;
        $quantity = max(1, (int) ($line['quantity'] ?? 1));
        $unitPrice = (float) ($line['unit_price'] ?? 0);

        if ($unitPrice <= 0 && $product) {
            // سعر الوحدة الافتراضي من قائمة أسعار العميل (أو السعر القياسي).
            $unitPrice = $this->listPriceFor($product, $customer);
        }

        $manual = isset($line['discount_percent']) ? (float) $line['discount_percent'] : null;
        $best = $this->bestDiscount($customer, $product, $quantity, $manual, $date);

        $gross = round($quantity * $unitPrice, 2);
        $discountAmount = round($gross * $best['percent'] / 100, 2);

        return [
            'product_id' => $product ? (int) $product->id : null,
            'description' => $line['description'],
            'quantity' => $quantity,
            'unit_price' => round($unitPrice, 2),
            'vat_rate' => (float) ($line['vat_rate'] ?? 15),
            'discount_percent' => $best['percent'],
            'discount_amount' => $discountAmount,
            'line_total' => round($gross - $discountAmount, 2),
            'discount_label' => $best['label'],
        ];
    }

    /** حلّ كل سطور فاتورة/عرض سعر لعميل معيّن. */
    public function resolveLines(?Customer $customer, array $lines, ?Carbon $date = null): array
    {
        return array_map(fn ($line) => $this->resolveLine($customer, $line, $date), $lines);
    }

    /**
     * حزمة التسعير لعميل واحد (JSON لنماذج الفاتورة ونقاط البيع):
     * أسعار قائمته لكل منتج + أفضل خصم ثابت (عميل/قائمة) + العروض
     * السارية + شرائح الكمية — لتعكس الواجهة نفس قاعدة الخادم.
     */
    public function customerPricing(?Customer $customer, ?Carbon $date = null): array
    {
        $list = $this->priceListForCustomer($customer);

        $prices = [];
        foreach (Product::where('is_active', true)->get() as $product) {
            $prices[(int) $product->id] = $this->listPriceFor($product, $customer);
        }

        $flatPercent = 0.0;
        if ($customer) {
            foreach (DiscountRule::where('is_active', true)
                ->whereIn('type', ['customer_percent', 'price_list_percent'])
                ->get() as $rule) {
                $applies = $rule->type === 'customer_percent'
                    ? (int) $rule->customer_id === (int) $customer->id
                    : ($customer->price_list_id !== null && (int) $rule->price_list_id === (int) $customer->price_list_id);
                if ($applies) {
                    $flatPercent = max($flatPercent, (float) $rule->percent);
                }
            }
        }

        return [
            'price_list_id' => $list ? $list->id : null,
            'price_list_name' => $list ? $list->name : null,
            'prices' => $prices,
            'flat_percent' => $flatPercent,
            'promotions' => $this->activePromotions($date)->map(fn (Promotion $p) => [
                'product_id' => $p->product_id ? (int) $p->product_id : null,
                'percent' => (float) $p->percent,
                'name' => $p->name,
            ])->values()->all(),
            'tiers' => DiscountRule::where('is_active', true)->where('type', 'quantity_tier')
                ->get()->map(fn (DiscountRule $r) => [
                    'product_id' => $r->product_id ? (int) $r->product_id : null,
                    'min_quantity' => (int) $r->min_quantity,
                    'percent' => (float) $r->percent,
                ])->values()->all(),
        ];
    }
}
