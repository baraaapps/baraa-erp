<?php

namespace Database\Seeders;

use App\Models\Account;
use App\Models\JournalEntry;
use App\Services\JournalService;
use Illuminate\Database\Seeder;

class AccountingSeeder extends Seeder
{
    /** Chart of accounts (code => [name, type]). */
    public const ACCOUNTS = [
        ['1010', 'الصندوق', 'asset'],
        ['1020', 'البنك — الراجحي', 'asset'],
        ['1030', 'العملاء', 'asset'],
        ['1040', 'المخزون', 'asset'],
        ['1050', 'أصول ثابتة — معدات', 'asset'],
        ['1051', 'أصول ثابتة — مركبات', 'asset'],
        ['1052', 'أصول ثابتة — أجهزة حاسوب', 'asset'],
        ['1053', 'أصول ثابتة — أثاث ومفروشات', 'asset'],
        ['1059', 'مجمع إهلاك الأصول الثابتة', 'asset'],
        ['1060', 'ضريبة قيمة مضافة مدخلة', 'asset'],
        ['1070', 'سلف الموظفين', 'asset'],
        ['2010', 'الموردون', 'liability'],
        ['2020', 'ضريبة القيمة المضافة المستحقة', 'liability'],
        ['2030', 'مستحقات الموظفين', 'liability'],
        ['2040', 'مستحقات نهاية الخدمة', 'liability'],
        ['3010', 'رأس المال', 'equity'],
        ['3020', 'أرباح محتجزة', 'equity'],
        ['4010', 'إيرادات المبيعات', 'revenue'],
        ['4020', 'إيرادات أخرى', 'revenue'],
        ['5010', 'تكلفة البضاعة المباعة', 'expense'],
        ['5020', 'الرواتب والأجور', 'expense'],
        ['5030', 'الإيجار', 'expense'],
        ['5040', 'مصروفات تشغيلية', 'expense'],
        ['5050', 'مصروف إهلاك الأصول الثابتة', 'expense'],
        ['5060', 'مصروف مكافأة نهاية الخدمة', 'expense'],
    ];

    public function run(): void
    {
        foreach (self::ACCOUNTS as [$code, $name, $type]) {
            Account::updateOrCreate(
                ['code' => $code],
                ['name' => $name, 'type' => $type, 'is_active' => true]
            );
        }

        // Opening entry (only once): Dr 1010 500,000 / Cr 3010 500,000.
        if (JournalEntry::count() === 0) {
            app(JournalService::class)->post('2026-01-01', 'قيد افتتاحي — رأس المال', [
                ['account_code' => '1010', 'debit' => 500000, 'credit' => 0, 'description' => 'رأس المال'],
                ['account_code' => '3010', 'debit' => 0, 'credit' => 500000, 'description' => 'رأس المال'],
            ]);
        }
    }
}
