<?php

namespace Tests\Unit;

use App\Models\FixedAsset;
use App\Services\FixedAssetService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FixedAssetTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\AccountingSeeder::class);
    }

    protected function makeAsset(array $overrides = []): FixedAsset
    {
        return FixedAsset::create(array_merge([
            'name' => 'سيارة اختبار',
            'category' => 'vehicles',
            'purchase_date' => '2026-01-15',
            'purchase_cost' => 85000,
            'useful_life_months' => 60,
            'residual_value' => 10000,
            'account_code' => '1051',
        ], $overrides));
    }

    public function test_monthly_amount_is_straight_line(): void
    {
        // (85000 − 10000) / 60 = 1250.00
        $this->assertSame(1250.0, $this->makeAsset()->monthlyAmount());
        // بدون قيمة متبقية: 24000 / 36 = 666.67
        $this->assertSame(666.67, $this->makeAsset([
            'category' => 'computers', 'purchase_cost' => 24000,
            'useful_life_months' => 36, 'residual_value' => 0,
        ])->monthlyAmount());
    }

    public function test_last_month_takes_rounding_remainder(): void
    {
        // 10000 / 3 = 3333.33 شهريًا؛ آخر شهر 3333.34 ليكتمل 10000.
        $asset = $this->makeAsset([
            'purchase_cost' => 10000, 'useful_life_months' => 3,
            'residual_value' => 0, 'purchase_date' => '2026-01-01',
        ]);
        $service = app(FixedAssetService::class);

        $this->assertSame(3333.33, $service->monthlyAmountFor($asset, '2026-01'));
        $this->assertSame(3333.33, $service->monthlyAmountFor($asset, '2026-02'));
        $this->assertSame(3333.34, $service->monthlyAmountFor($asset, '2026-03'));
    }

    public function test_monthly_amount_is_zero_outside_useful_life(): void
    {
        $asset = $this->makeAsset(['purchase_date' => '2026-01-15', 'useful_life_months' => 2]);
        $service = app(FixedAssetService::class);

        $this->assertSame(0.0, $service->monthlyAmountFor($asset, '2025-12'));
        // (85000 − 10000) / 2 = 37500.00
        $this->assertSame(37500.0, $service->monthlyAmountFor($asset, '2026-01'));
        $this->assertSame(37500.0, $service->monthlyAmountFor($asset, '2026-02'));
        $this->assertSame(0.0, $service->monthlyAmountFor($asset, '2026-03'));
    }

    public function test_book_value_falls_with_depreciation(): void
    {
        $asset = $this->makeAsset();
        $asset->depreciations()->create(['month' => '2026-01', 'amount' => 1250]);
        $asset->depreciations()->create(['month' => '2026-02', 'amount' => 1250]);

        $this->assertSame(2500.0, $asset->fresh()->accumulatedDepreciation());
        $this->assertSame(82500.0, $asset->fresh()->bookValue());
    }

    public function test_schedule_marks_posted_and_pending_months(): void
    {
        $asset = $this->makeAsset([
            'purchase_cost' => 12000, 'useful_life_months' => 3,
            'residual_value' => 0, 'purchase_date' => '2026-01-01',
        ]);
        $asset->depreciations()->create(['month' => '2026-01', 'amount' => 4000]);

        $schedule = app(FixedAssetService::class)->schedule($asset->fresh());

        $this->assertCount(3, $schedule);
        $this->assertSame('2026-01', $schedule[0]['month']);
        $this->assertSame('posted', $schedule[0]['status']);
        $this->assertSame(4000.0, $schedule[0]['expected']);
        $this->assertSame('pending', $schedule[1]['status']);
        $this->assertSame('2026-03', $schedule[2]['month']);
        $this->assertSame(4000.0, $schedule[2]['expected']);
    }

    public function test_create_asset_validates_cost_life_and_residual(): void
    {
        $service = app(FixedAssetService::class);

        $this->expectException(\InvalidArgumentException::class);
        $service->createAsset([
            'name' => 'أصل خاطئ', 'category' => 'equipment',
            'purchase_date' => '2026-01-01', 'purchase_cost' => 1000,
            'useful_life_months' => 12, 'residual_value' => 1000,
        ]);
    }
}
