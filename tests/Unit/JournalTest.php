<?php

namespace Tests\Unit;

use App\Models\Account;
use App\Models\JournalEntry;
use App\Services\JournalService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\TestCase;

class JournalTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        foreach ([
            ['1010', 'الصندوق', 'asset'],
            ['2010', 'الموردون', 'liability'],
            ['3010', 'رأس المال', 'equity'],
            ['4010', 'إيرادات المبيعات', 'revenue'],
            ['5010', 'تكلفة البضاعة المباعة', 'expense'],
        ] as [$code, $name, $type]) {
            Account::create(['code' => $code, 'name' => $name, 'type' => $type]);
        }
    }

    public function test_balanced_post_creates_entry_with_number(): void
    {
        $entry = app(JournalService::class)->post('2026-02-01', 'قيد اختبار', [
            ['account_code' => '1010', 'debit' => 1000.00, 'credit' => 0],
            ['account_code' => '3010', 'debit' => 0, 'credit' => 1000.00],
        ]);

        $this->assertInstanceOf(JournalEntry::class, $entry);
        $this->assertSame('JE-2026-0001', $entry->number);
        $this->assertCount(2, $entry->lines);
        $this->assertSame(1000.0, $entry->totalDebit());
        $this->assertSame(1000.0, $entry->totalCredit());

        $second = app(JournalService::class)->post('2026-02-02', 'قيد ثانٍ', [
            ['account_code' => '1010', 'debit' => 500, 'credit' => 0],
            ['account_code' => '4010', 'debit' => 0, 'credit' => 500],
        ]);
        $this->assertSame('JE-2026-0002', $second->number);
    }

    public function test_unbalanced_post_throws(): void
    {
        $this->expectException(InvalidArgumentException::class);

        app(JournalService::class)->post('2026-02-01', 'قيد غير متوازن', [
            ['account_code' => '1010', 'debit' => 1000, 'credit' => 0],
            ['account_code' => '3010', 'debit' => 0, 'credit' => 900],
        ]);
    }

    public function test_line_with_debit_and_credit_throws(): void
    {
        $this->expectException(InvalidArgumentException::class);

        app(JournalService::class)->post('2026-02-01', 'مدين ودائن معًا', [
            ['account_code' => '1010', 'debit' => 100, 'credit' => 100],
            ['account_code' => '3010', 'debit' => 0, 'credit' => 200],
        ]);
    }

    public function test_zero_line_throws(): void
    {
        $this->expectException(InvalidArgumentException::class);

        app(JournalService::class)->post('2026-02-01', 'سطر صفري', [
            ['account_code' => '1010', 'debit' => 0, 'credit' => 0],
            ['account_code' => '3010', 'debit' => 0, 'credit' => 0],
        ]);
    }

    public function test_unknown_account_throws(): void
    {
        $this->expectException(InvalidArgumentException::class);

        app(JournalService::class)->post('2026-02-01', 'حساب غير موجود', [
            ['account_code' => '9999', 'debit' => 100, 'credit' => 0],
            ['account_code' => '3010', 'debit' => 0, 'credit' => 100],
        ]);
    }

    public function test_account_balance_math(): void
    {
        $service = app(JournalService::class);

        // Asset: debit - credit.
        $service->post('2026-02-01', 'إيداع', [
            ['account_code' => '1010', 'debit' => 5000, 'credit' => 0],
            ['account_code' => '3010', 'debit' => 0, 'credit' => 5000],
        ]);
        $service->post('2026-02-02', 'صرف', [
            ['account_code' => '5010', 'debit' => 1200, 'credit' => 0],
            ['account_code' => '1010', 'debit' => 0, 'credit' => 1200],
        ]);

        $this->assertSame(3800.0, $service->accountBalance('1010'));
        $this->assertSame(5000.0, $service->accountBalance('3010'));
        $this->assertSame(1200.0, $service->accountBalance('5010'));

        // Revenue: credit - debit.
        $service->post('2026-02-03', 'بيع', [
            ['account_code' => '1010', 'debit' => 2300, 'credit' => 0],
            ['account_code' => '4010', 'debit' => 0, 'credit' => 2300],
        ]);
        $this->assertSame(2300.0, $service->accountBalance('4010'));

        // Trial balance must balance.
        $trial = $service->trialBalance();
        $this->assertSame($trial['total_debit'], $trial['total_credit']);
        $this->assertSame(7300.0, $trial['total_debit']);
    }
}
