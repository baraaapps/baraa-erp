<?php

namespace Database\Seeders;

use App\Models\FixedAsset;
use App\Services\FixedAssetService;
use Illuminate\Database\Seeder;

/**
 * أصول ثابتة تجريبية (v1.4): تُنشأ عبر FixedAssetService فيرحّل قيد
 * الشراء لكل أصل، ثم يُرحَّل إهلاك الأشهر من شهر الشراء حتى 2026-11
 * لتظهر الأرصدة ومجمع الإهلاك في الميزانية.
 */
class AssetsSeeder extends Seeder
{
    public function run(): void
    {
        if (FixedAsset::count() > 0) {
            return;
        }

        $service = app(FixedAssetService::class);

        $service->createAsset([
            'name' => 'سيارة تويوتا هايلكس 2026',
            'category' => 'vehicles',
            'purchase_date' => '2026-01-15',
            'purchase_cost' => 85000,
            'useful_life_months' => 60,
            'residual_value' => 10000,
            'location' => 'الرياض — الفرع الرئيسي',
            'payment_method' => 'bank',
        ]);

        $service->createAsset([
            'name' => 'طقم أثاث مكتبي',
            'category' => 'furniture',
            'purchase_date' => '2026-02-01',
            'purchase_cost' => 18000,
            'useful_life_months' => 60,
            'residual_value' => 1000,
            'location' => 'الرياض — المكتب الرئيسي',
            'payment_method' => 'cash',
        ]);

        $service->createAsset([
            'name' => 'أجهزة حاسوب مكتبية (10 أجهزة)',
            'category' => 'computers',
            'purchase_date' => '2026-03-01',
            'purchase_cost' => 24000,
            'useful_life_months' => 36,
            'residual_value' => 0,
            'location' => 'الرياض — المكتب الرئيسي',
            'payment_method' => 'cash',
        ]);

        // إهلاك شهري من 2026-01 حتى 2026-11 (التشغيل مُكرَّر آمن).
        for ($m = 1; $m <= 11; $m++) {
            $service->runMonthly(sprintf('2026-%02d', $m));
        }
    }
}
