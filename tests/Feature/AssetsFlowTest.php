<?php

namespace Tests\Feature;

use App\Models\FixedAsset;
use App\Models\JournalEntry;
use App\Models\User;
use App\Services\FixedAssetService;
use App\Services\JournalService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AssetsFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\AccountingSeeder::class);
    }

    protected function makeAsset(array $overrides = []): FixedAsset
    {
        return app(FixedAssetService::class)->createAsset(array_merge([
            'name' => 'سيارة تويوتا هايلكس 2026',
            'category' => 'vehicles',
            'purchase_date' => '2026-01-15',
            'purchase_cost' => 85000,
            'useful_life_months' => 60,
            'residual_value' => 10000,
            'payment_method' => 'bank',
        ], $overrides));
    }

    public function test_asset_pages_return_200(): void
    {
        $asset = $this->makeAsset();

        $this->get(route('assets.index'))->assertOk();
        $this->get(route('assets.create'))->assertOk();
        $this->get(route('assets.show', $asset))->assertOk()
            ->assertSee('جدول الإهلاك')
            ->assertSee('2026-01');
    }

    public function test_create_asset_posts_purchase_journal(): void
    {
        $cashBefore = app(JournalService::class)->accountBalance('1020');

        $response = $this->post(route('assets.store'), [
            'name' => 'طابعة ليزر',
            'category' => 'equipment',
            'purchase_date' => '2026-02-01',
            'purchase_cost' => 12000,
            'useful_life_years' => 5,
            'residual_value' => 0,
            'payment_method' => 'bank',
        ]);

        $asset = FixedAsset::where('name', 'طابعة ليزر')->firstOrFail();
        $response->assertRedirect(route('assets.show', $asset));
        $this->assertSame('1050', $asset->account_code);
        $this->assertSame(60, $asset->useful_life_months);
        $this->assertSame(200.0, $asset->monthlyAmount());
        $this->assertSame(12000.0, app(JournalService::class)->accountBalance('1050'));
        $this->assertSame($cashBefore - 12000, app(JournalService::class)->accountBalance('1020'));
    }

    public function test_depreciation_run_posts_balanced_journal_and_is_idempotent(): void
    {
        $asset = $this->makeAsset();
        $service = app(FixedAssetService::class);

        $entry = $service->runMonthly('2026-01');

        $this->assertNotNull($entry);
        $this->assertSame($entry->totalDebit(), $entry->totalCredit());
        $this->assertSame(1250.0, $entry->totalDebit());
        $this->assertSame(1, $asset->fresh()->depreciations()->count());
        $this->assertSame(1250.0, app(JournalService::class)->accountBalance('5050'));
        $this->assertSame(-1250.0, app(JournalService::class)->accountBalance('1059'));

        // إعادة التشغيل لنفس الشهر: لا قيد جديد ولا صف إهلاك جديد.
        $this->assertNull($service->runMonthly('2026-01'));
        $this->assertSame(1, JournalEntry::where('reference_type', 'asset_depreciation')->count());
        $this->assertSame(1, $asset->fresh()->depreciations()->count());
    }

    public function test_depreciation_run_via_http_and_second_month_accumulates(): void
    {
        $this->makeAsset();

        $this->post(route('assets.depreciate'), ['month' => '2026-01'])
            ->assertRedirect()->assertSessionHas('success');
        $this->post(route('assets.depreciate'), ['month' => '2026-02'])
            ->assertRedirect()->assertSessionHas('success');

        $this->assertSame(2500.0, app(JournalService::class)->accountBalance('5050'));
        $this->assertSame(-2500.0, app(JournalService::class)->accountBalance('1059'));
        $this->assertSame(82500.0, FixedAsset::first()->bookValue());

        // إعادة ترحيل يناير عبر HTTP: رسالة «لا يوجد إهلاك» ولا قيد جديد.
        $count = JournalEntry::count();
        $this->post(route('assets.depreciate'), ['month' => '2026-01'])
            ->assertRedirect()->assertSessionHas('success');
        $this->assertSame($count, JournalEntry::count());
    }

    public function test_disposal_with_gain_posts_correct_journal(): void
    {
        $asset = $this->makeAsset();
        app(FixedAssetService::class)->runMonthly('2026-01'); // مجمع 1250، دفترية 83750

        $entry = app(FixedAssetService::class)->dispose($asset, 90000, '2026-02-10', 'cash');

        $this->assertSame($entry->totalDebit(), $entry->totalCredit());
        // مدين: 1059 (1250) + 1010 (90000) = 91250
        // دائن: 1051 (85000) + 4020 ربح (6250) = 91250
        $this->assertSame(91250.0, $entry->totalDebit());
        $this->assertSame(0.0, app(JournalService::class)->accountBalance('1051'));
        $this->assertSame(0.0, app(JournalService::class)->accountBalance('1059'));
        $this->assertSame(6250.0, app(JournalService::class)->accountBalance('4020'));
        $this->assertTrue($asset->fresh()->isDisposed());
    }

    public function test_disposal_with_loss_and_scrapping(): void
    {
        // خسارة: بيع بأقل من الدفترية.
        $asset = $this->makeAsset();
        app(FixedAssetService::class)->runMonthly('2026-01');
        $entry = app(FixedAssetService::class)->dispose($asset, 80000, '2026-02-10', 'bank');

        // مدين: 1059 (1250) + 1020 (80000) + 5040 خسارة (3750) = 85000 = دائن 1051
        $this->assertSame(85000.0, $entry->totalDebit());
        $this->assertSame($entry->totalDebit(), $entry->totalCredit());
        $this->assertSame(3750.0, app(JournalService::class)->accountBalance('5040'));

        // شطب بدون مقابل: الخسارة = القيمة الدفترية كاملة.
        $scrapped = $this->makeAsset([
            'name' => 'أثاث تالف', 'category' => 'furniture',
            'purchase_cost' => 6000, 'useful_life_months' => 60, 'residual_value' => 0,
        ]);
        $entry2 = app(FixedAssetService::class)->dispose($scrapped, null, '2026-02-11', 'cash');
        $this->assertSame(6000.0, $entry2->totalDebit());
        $this->assertSame(6000.0, app(JournalService::class)->accountBalance('5040') - 3750.0);
    }

    public function test_disposal_blocks_re_disposal_and_further_depreciation(): void
    {
        $asset = $this->makeAsset();
        $service = app(FixedAssetService::class);
        $service->runMonthly('2026-01');
        $service->dispose($asset, 80000, '2026-02-10', 'cash');

        $this->expectException(\InvalidArgumentException::class);
        $service->dispose($asset, 1000, '2026-03-01', 'cash');
    }

    public function test_disposed_asset_gets_no_further_depreciation(): void
    {
        $asset = $this->makeAsset();
        $service = app(FixedAssetService::class);
        $service->runMonthly('2026-01');
        $service->dispose($asset, 80000, '2026-02-10', 'cash');

        $this->assertNull($service->runMonthly('2026-02'));
        $this->assertSame(1, $asset->fresh()->depreciations()->count());
        $this->assertSame(1250.0, $asset->fresh()->accumulatedDepreciation());
    }

    public function test_balance_sheet_includes_net_fixed_assets(): void
    {
        $this->makeAsset();
        app(FixedAssetService::class)->runMonthly('2026-01');

        // صافي الأصول الثابتة = 85000 − 1250 = 83750
        $response = $this->get(route('accounting.balance-sheet'))->assertOk();
        $response->assertSee('صافي الأصول الثابتة');
        $response->assertSee('83,750.00');
        $response->assertSee('متوازنة');

        // CSV يتضمن الصف نفسه.
        $csv = $this->get(route('reports.balance-sheet.csv'))->assertOk();
        $this->assertStringContainsString('صافي الأصول الثابتة', $csv->getContent());
    }

    public function test_warehouse_user_cannot_access_assets_and_accountant_can_manage(): void
    {
        $warehouse = User::where('email', 'warehouse@baraaapps.com')->firstOrFail();
        $accountant = User::where('email', 'accountant@baraaapps.com')->firstOrFail();

        $this->actingAs($warehouse);
        $this->get(route('assets.index'))->assertForbidden();
        $this->post(route('assets.store'), [
            'name' => 'محاولة', 'category' => 'equipment', 'purchase_date' => '2026-01-01',
            'purchase_cost' => 100, 'useful_life_months' => 12, 'payment_method' => 'cash',
        ])->assertForbidden();
        $this->assertSame(0, FixedAsset::count());

        $this->actingAs($accountant);
        $this->get(route('assets.index'))->assertOk();
        $this->post(route('assets.store'), [
            'name' => 'مكتب خشبي', 'category' => 'furniture', 'purchase_date' => '2026-01-01',
            'purchase_cost' => 3000, 'useful_life_months' => 60, 'payment_method' => 'cash',
        ])->assertRedirect();
        $this->assertSame(1, FixedAsset::count());
    }
}
