<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\User;
use Database\Seeders\AccountingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReportsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AccountingSeeder::class);
    }

    public function test_cash_flow_page_loads_and_reconciles(): void
    {
        $response = $this->get(route('reports.cash-flow', ['month' => '2026-01']));

        $response->assertOk();
        $response->assertSee('قائمة التدفقات النقدية');
        $response->assertSee('مطابقة مع رصيد النقدية');
        $response->assertSee('500,000.00'); // رصيد أول الفترة من القيد الافتتاحي
    }

    public function test_cash_flow_csv_download_has_bom_and_headers(): void
    {
        $response = $this->get(route('reports.cash-flow.csv', ['month' => '2026-01']));

        $response->assertOk();
        $response->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
        $this->assertSame("\xEF\xBB\xBF", substr($response->getContent(), 0, 3));
        $response->assertSee('القسم');
        $response->assertSee('رصيد آخر الفترة');
    }

    public function test_receivables_aging_page_and_csv(): void
    {
        $customer = Customer::create(['name' => 'شركة النور للتجارة']);
        Invoice::create([
            'number' => 'INV-2026-0001', 'customer_id' => $customer->id,
            'date' => '2026-11-01', 'due_date' => '2026-10-01',
            'subtotal' => 2000.00, 'vat_amount' => 0, 'total' => 2000.00,
            'paid_amount' => 500.00, 'status' => 'partially_paid',
        ]);

        $response = $this->get(route('reports.receivables-aging', ['as_of' => '2026-12-05']));
        $response->assertOk();
        $response->assertSee('أعمار الذمم المدينة');
        $response->assertSee('شركة النور للتجارة');
        $response->assertSee('1,500.00');

        $csv = $this->get(route('reports.receivables-aging.csv', ['as_of' => '2026-12-05']));
        $csv->assertOk();
        $this->assertSame("\xEF\xBB\xBF", substr($csv->getContent(), 0, 3));
        $csv->assertSee('العميل');
        $csv->assertSee('شركة النور للتجارة');
        $csv->assertSee('1500.00');
    }

    public function test_payables_aging_page_and_csv(): void
    {
        $response = $this->get(route('reports.payables-aging'));
        $response->assertOk();
        $response->assertSee('أعمار الذمم الدائنة');

        $csv = $this->get(route('reports.payables-aging.csv'));
        $csv->assertOk();
        $csv->assertSee('المورد');
    }

    public function test_existing_reports_csv_exports(): void
    {
        $this->get(route('reports.trial-balance.csv'))->assertOk()->assertSee('الكود');
        $this->get(route('reports.profit-loss.csv'))->assertOk()->assertSee('صافي الدخل');
        $this->get(route('reports.balance-sheet.csv'))->assertOk()->assertSee('إجمالي الأصول');
    }

    public function test_existing_report_pages_have_print_and_csv_buttons(): void
    {
        $this->get(route('accounting.trial-balance'))->assertOk()->assertSee('طباعة التقرير');
        $this->get(route('accounting.profit-loss'))->assertOk()->assertSee('تنزيل CSV');
        $this->get(route('accounting.balance-sheet'))->assertOk()->assertSee('تنزيل CSV');
    }

    public function test_warehouse_user_cannot_access_reports(): void
    {
        $warehouse = User::where('email', 'warehouse@baraaapps.com')->first();
        $this->actingAs($warehouse);

        $this->get(route('reports.cash-flow'))->assertForbidden();
        $this->get(route('reports.receivables-aging'))->assertForbidden();
        $this->get(route('reports.trial-balance.csv'))->assertForbidden();
    }

    public function test_accountant_can_access_reports(): void
    {
        $accountant = User::where('email', 'accountant@baraaapps.com')->first();
        $this->actingAs($accountant);

        $this->get(route('reports.cash-flow'))->assertOk();
        $this->get(route('reports.receivables-aging'))->assertOk();
        $this->get(route('reports.payables-aging'))->assertOk();
    }
}
