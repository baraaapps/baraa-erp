<?php

namespace Tests\Unit;

use App\Models\Account;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Supplier;
use App\Models\SupplierBill;
use App\Services\JournalService;
use App\Services\ReportService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReportServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        foreach ([
            ['1010', 'الصندوق', 'asset'],
            ['1020', 'البنك — الراجحي', 'asset'],
            ['1030', 'العملاء', 'asset'],
            ['1050', 'أصول ثابتة — معدات', 'asset'],
            ['2010', 'الموردون', 'liability'],
            ['3010', 'رأس المال', 'equity'],
            ['4010', 'إيرادات المبيعات', 'revenue'],
            ['5010', 'تكلفة البضاعة المباعة', 'expense'],
        ] as [$code, $name, $type]) {
            Account::create(['code' => $code, 'name' => $name, 'type' => $type]);
        }

        // قيد افتتاحي: رأس مال 500,000 نقدًا في الصندوق (2026-01-01).
        app(JournalService::class)->post('2026-01-01', 'قيد افتتاحي', [
            ['account_code' => '1010', 'debit' => 500000.00, 'credit' => 0],
            ['account_code' => '3010', 'debit' => 0, 'credit' => 500000.00],
        ]);
    }

    public function test_cash_flow_reconciles_with_cash_balances(): void
    {
        $journals = app(JournalService::class);

        // تحصيل من عميل (تشغيلي داخل): +11,500
        $journals->post('2026-02-05', 'تحصيل فاتورة', [
            ['account_code' => '1010', 'debit' => 11500.00, 'credit' => 0],
            ['account_code' => '1030', 'debit' => 0, 'credit' => 11500.00],
        ]);
        // سداد لمورد من البنك (تشغيلي خارج): −5,000
        $journals->post('2026-02-10', 'سداد مورد', [
            ['account_code' => '2010', 'debit' => 5000.00, 'credit' => 0],
            ['account_code' => '1020', 'debit' => 0, 'credit' => 5000.00],
        ]);
        // شراء معدات نقدًا (استثماري خارج): −20,000
        $journals->post('2026-02-15', 'شراء معدات', [
            ['account_code' => '1050', 'debit' => 20000.00, 'credit' => 0],
            ['account_code' => '1010', 'debit' => 0, 'credit' => 20000.00],
        ]);
        // زيادة رأس مال في البنك (تمويلي داخل): +50,000
        $journals->post('2026-02-20', 'زيادة رأس المال', [
            ['account_code' => '1020', 'debit' => 50000.00, 'credit' => 0],
            ['account_code' => '3010', 'debit' => 0, 'credit' => 50000.00],
        ]);
        // قيد خارج الفترة (مارس) يجب ألا يؤثر في فبراير.
        $journals->post('2026-03-02', 'قيد مارس', [
            ['account_code' => '1010', 'debit' => 1000.00, 'credit' => 0],
            ['account_code' => '4010', 'debit' => 0, 'credit' => 1000.00],
        ]);

        $report = app(ReportService::class)->cashFlow(Carbon::parse('2026-02-01'), Carbon::parse('2026-02-28'));

        $this->assertSame(500000.00, $report['opening']);
        $this->assertSame(6500.00, $report['sections']['operating']['net']);
        $this->assertSame(-20000.00, $report['sections']['investing']['net']);
        $this->assertSame(50000.00, $report['sections']['financing']['net']);
        $this->assertSame(36500.00, $report['net_change']);
        $this->assertSame(536500.00, $report['closing']);
        $this->assertSame($report['closing'], $report['balance_as_of_to']);
        $this->assertTrue($report['reconciled']);

        // مطابقة مستقلة مع رصيد حسابي النقدية حتى نهاية الفترة.
        $cashBalance = round(
            Account::where('code', '1010')->first()->balance()
            + Account::where('code', '1020')->first()->balance()
            - 1000.00, // قيد مارس (بعد الفترة) مستبعد
            2
        );
        $this->assertSame($cashBalance, $report['closing']);
    }

    public function test_cash_flow_with_no_activity_in_period(): void
    {
        $report = app(ReportService::class)->cashFlow(Carbon::parse('2026-02-01'), Carbon::parse('2026-02-28'));

        $this->assertSame(500000.00, $report['opening']);
        $this->assertSame(0.0, $report['net_change']);
        $this->assertSame(500000.00, $report['closing']);
        $this->assertTrue($report['reconciled']);
        $this->assertSame([], $report['sections']['operating']['rows']);
    }

    public function test_bucket_for_boundaries(): void
    {
        $this->assertSame('current', ReportService::bucketFor(0));
        $this->assertSame('current', ReportService::bucketFor(-5));
        $this->assertSame('1_30', ReportService::bucketFor(1));
        $this->assertSame('1_30', ReportService::bucketFor(30));
        $this->assertSame('31_60', ReportService::bucketFor(31));
        $this->assertSame('31_60', ReportService::bucketFor(60));
        $this->assertSame('61_90', ReportService::bucketFor(61));
        $this->assertSame('61_90', ReportService::bucketFor(90));
        $this->assertSame('90plus', ReportService::bucketFor(91));
        $this->assertSame('90plus', ReportService::bucketFor(400));
    }

    public function test_receivables_aging_assigns_invoices_to_correct_buckets(): void
    {
        $asOf = Carbon::parse('2026-12-05');
        $customer = Customer::create(['name' => 'شركة النور للتجارة']);

        $cases = [
            // [days overdue, remaining, status]
            [-10, 1000.00, 'issued'],        // غير مستحق بعد
            [10, 2000.00, 'issued'],         // 1–30
            [45, 3000.00, 'partially_paid'], // 31–60
            [75, 4000.00, 'issued'],         // 61–90
            [120, 5000.00, 'overdue'],       // 90+
        ];

        foreach ($cases as $i => [$days, $remaining, $status]) {
            $due = $asOf->copy()->subDays($days)->toDateString();
            Invoice::create([
                'number' => sprintf('INV-2026-%04d', $i + 1),
                'customer_id' => $customer->id,
                'date' => $asOf->copy()->subDays($days + 10)->toDateString(),
                'due_date' => $due,
                'subtotal' => $remaining,
                'vat_amount' => 0,
                'total' => $remaining,
                'paid_amount' => 0,
                'status' => $status,
            ]);
        }

        // فاتورة مدفوعة بالكامل + مسودة: يجب استبعادهما.
        Invoice::create([
            'number' => 'INV-2026-0006', 'customer_id' => $customer->id,
            'date' => '2026-11-01', 'due_date' => '2026-08-01',
            'subtotal' => 9999.00, 'vat_amount' => 0, 'total' => 9999.00,
            'paid_amount' => 9999.00, 'status' => 'paid',
        ]);
        Invoice::create([
            'number' => 'INV-2026-0007', 'customer_id' => $customer->id,
            'date' => '2026-11-01', 'due_date' => '2026-08-01',
            'subtotal' => 8888.00, 'vat_amount' => 0, 'total' => 8888.00,
            'paid_amount' => 0, 'status' => 'draft',
        ]);

        $aging = app(ReportService::class)->receivablesAging($asOf);

        $this->assertSame('2026-12-05', $aging['as_of']);
        $this->assertSame(15000.00, $aging['total']);
        $this->assertSame(14000.00, $aging['overdue_total']);
        $this->assertSame(1000.00, $aging['totals']['current']);
        $this->assertSame(2000.00, $aging['totals']['1_30']);
        $this->assertSame(3000.00, $aging['totals']['31_60']);
        $this->assertSame(4000.00, $aging['totals']['61_90']);
        $this->assertSame(5000.00, $aging['totals']['90plus']);

        $this->assertCount(1, $aging['rows']);
        $this->assertSame('شركة النور للتجارة', $aging['rows'][0]['party_name']);
        $this->assertCount(5, $aging['rows'][0]['documents']);
        // مرتبة حسب تاريخ الاستحقاق تصاعديًا: الأقدم (120 يومًا) أولًا.
        $this->assertSame('90plus', $aging['rows'][0]['documents'][0]['bucket']);
        $this->assertSame('current', $aging['rows'][0]['documents'][4]['bucket']);
    }

    public function test_payables_aging_assigns_bills_to_correct_buckets(): void
    {
        $asOf = Carbon::parse('2026-12-05');
        $supplier = Supplier::create(['name' => 'شركة الخليج للتوريدات']);

        SupplierBill::create([
            'number' => 'BILL-2026-0001', 'supplier_id' => $supplier->id,
            'date' => '2026-11-20', 'due_date' => '2026-11-25',
            'subtotal' => 7000.00, 'vat_amount' => 0, 'total' => 7000.00,
            'paid_amount' => 2000.00, 'status' => 'partially_paid',
        ]);
        SupplierBill::create([
            'number' => 'BILL-2026-0002', 'supplier_id' => $supplier->id,
            'date' => '2026-08-01', 'due_date' => '2026-08-15',
            'subtotal' => 3000.00, 'vat_amount' => 0, 'total' => 3000.00,
            'paid_amount' => 0, 'status' => 'issued',
        ]);

        $aging = app(ReportService::class)->payablesAging($asOf);

        $this->assertSame(8000.00, $aging['total']);
        $this->assertSame(5000.00, $aging['totals']['1_30']); // 10 أيام تأخر، متبقي 5000
        $this->assertSame(3000.00, $aging['totals']['90plus']); // 112 يومًا
    }

    public function test_to_csv_has_bom_and_expected_rows(): void
    {
        $csv = ReportService::toCsv(['العميل', 'الإجمالي (ر.س)'], [
            ['شركة النور', '1500.00'],
            ['مؤسسة الأفق', '250.50'],
        ]);

        $this->assertSame("\xEF\xBB\xBF", substr($csv, 0, 3));
        $this->assertStringContainsString('العميل', $csv);
        $this->assertStringContainsString('شركة النور', $csv);
        $this->assertStringContainsString('250.50', $csv);
        $lines = array_filter(explode("\n", trim($csv)));
        $this->assertCount(3, $lines); // سطر عناوين + سطران
    }
}
