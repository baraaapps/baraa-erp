<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Services\JournalService;
use Database\Seeders\AccountingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccountingFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_coa_page_loads_with_seeded_accounts(): void
    {
        $this->seed(AccountingSeeder::class);

        // دليل الحسابات: 17 حسابًا أصليًا + 5 حسابات أصول ثابتة/إهلاك (v1.4)
        // + 3 حسابات سلف ونهاية خدمة (v1.8: 1070، 2040، 5060).
        $this->assertSame(25, Account::count());

        $response = $this->get(route('accounting.index'));

        $response->assertOk();
        $response->assertSee('الصندوق');
        $response->assertSee('رأس المال');
        $response->assertSee('500,000.00');
    }

    public function test_trial_balance_balances_after_seed_like_posts(): void
    {
        $this->seed(AccountingSeeder::class);

        $service = app(JournalService::class);

        // A sale in the current year: Dr cash 1,150 / Cr revenue 1,000 / Cr VAT 150.
        $service->post(now()->format('Y-m-d'), 'بيع نقدي', [
            ['account_code' => '1010', 'debit' => 1150, 'credit' => 0],
            ['account_code' => '4010', 'debit' => 0, 'credit' => 1000],
            ['account_code' => '2020', 'debit' => 0, 'credit' => 150],
        ]);

        $trial = $service->trialBalance();
        $this->assertSame($trial['total_debit'], $trial['total_credit']);

        $response = $this->get(route('accounting.trial-balance'));
        $response->assertOk();
        $response->assertSee('متوازن');

        $this->get(route('accounting.journals'))->assertOk();
        $this->get(route('accounting.profit-loss'))->assertOk()->assertSee('صافي الدخل');
        $this->get(route('accounting.balance-sheet'))->assertOk()->assertSee('متوازنة');
    }

    public function test_journal_show_page_loads(): void
    {
        $this->seed(AccountingSeeder::class);

        $entry = app(JournalService::class)->post('2026-03-01', 'قيد عرض', [
            ['account_code' => '1010', 'debit' => 100, 'credit' => 0],
            ['account_code' => '4020', 'debit' => 0, 'credit' => 100],
        ]);

        $this->get(route('accounting.journal.show', $entry))
            ->assertOk()
            ->assertSee($entry->number)
            ->assertSee('إيرادات أخرى');
    }
}
