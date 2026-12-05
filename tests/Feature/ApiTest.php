<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\JournalEntry;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApiTest extends TestCase
{
    use RefreshDatabase;

    protected string $adminToken;
    protected string $salesToken;
    protected string $warehouseToken;
    protected Product $mouse;
    protected int $mouseStock;
    protected Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(\Database\Seeders\AccountingSeeder::class);
        $this->seed(\Database\Seeders\InventorySeeder::class);
        $this->seed(\Database\Seeders\SalesSeeder::class);
        $this->seed(\Database\Seeders\HrSeeder::class);

        $this->adminToken = ApiToken::createFor(
            User::where('email', 'admin@baraaapps.com')->first(), 'اختبار مدير'
        )['plain'];
        $this->salesToken = ApiToken::createFor(
            User::where('email', 'sales@baraaapps.com')->first(), 'اختبار مبيعات'
        )['plain'];
        $this->warehouseToken = ApiToken::createFor(
            User::where('email', 'warehouse@baraaapps.com')->first(), 'اختبار مستودع'
        )['plain'];

        $this->mouse = Product::where('name', 'ماوس لاسلكي')->firstOrFail();
        // الفواتير المزروعة المصدرة تستهلك جزءًا من مخزون الماوس (50 افتتاحي).
        $this->mouseStock = $this->mouse->currentStock(1);
        $this->customer = Customer::where('name', 'شركة النور للتجارة')->firstOrFail();
    }

    protected function api(string $method, string $uri, ?string $token = null, array $data = [])
    {
        $test = $this;

        if ($token !== null) {
            $test = $this->withHeaders(['Authorization' => 'Bearer '.$token]);
        }

        return $test->json($method, $uri, $data);
    }

    protected function invoicePayload(array $overrides = []): array
    {
        return array_merge([
            'customer_id' => $this->customer->id,
            'date' => '2026-12-05',
            'lines' => [
                ['product_id' => $this->mouse->id, 'description' => 'ماوس لاسلكي', 'quantity' => 2],
            ],
        ], $overrides);
    }

    /* ================= المصادقة ================= */

    public function test_missing_token_returns_401_envelope(): void
    {
        $response = $this->api('GET', '/api/v1/customers');

        $response->assertStatus(401)
            ->assertJsonPath('success', false)
            ->assertJsonPath('error.code', 'unauthenticated');
        $this->assertNotEmpty($response->json('error.message'));
        $this->assertNotEmpty($response->json('error.message_en'));
    }

    public function test_invalid_token_returns_401(): void
    {
        $this->api('GET', '/api/v1/customers', 'not-a-real-token')
            ->assertStatus(401)
            ->assertJsonPath('error.code', 'unauthenticated');
    }

    public function test_revoked_token_returns_401(): void
    {
        ['token' => $token, 'plain' => $plain] = ApiToken::createFor(
            User::where('email', 'admin@baraaapps.com')->first(), 'سيلغى'
        );
        $token->revoke();

        $this->api('GET', '/api/v1/customers', $plain)
            ->assertStatus(401)
            ->assertJsonPath('error.code', 'unauthenticated');
    }

    public function test_valid_token_updates_last_used_at(): void
    {
        $this->api('GET', '/api/v1/customers', $this->adminToken)->assertOk();

        $token = ApiToken::where('token_hash', ApiToken::hash($this->adminToken))->first();
        $this->assertNotNull($token->last_used_at);
    }

    /* ================= الصلاحيات عبر API ================= */

    public function test_warehouse_user_cannot_create_invoice_via_api(): void
    {
        $before = Invoice::count();

        $this->api('POST', '/api/v1/invoices', $this->warehouseToken, $this->invoicePayload())
            ->assertStatus(403);

        $this->assertEquals($before, Invoice::count());
    }

    public function test_warehouse_user_cannot_list_customers_via_api(): void
    {
        $this->api('GET', '/api/v1/customers', $this->warehouseToken)->assertStatus(403);
    }

    public function test_sales_user_cannot_list_employees_via_api(): void
    {
        $this->api('GET', '/api/v1/employees', $this->salesToken)->assertStatus(403);
    }

    public function test_sales_user_can_create_invoice_via_api(): void
    {
        $this->api('POST', '/api/v1/invoices', $this->salesToken, $this->invoicePayload())
            ->assertStatus(201);
    }

    /* ================= العملاء ================= */

    public function test_list_customers_with_pagination_meta(): void
    {
        $response = $this->api('GET', '/api/v1/customers?per_page=2', $this->adminToken);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('meta.current_page', 1)
            ->assertJsonPath('meta.per_page', 2)
            ->assertJsonPath('meta.total', 5)
            ->assertJsonPath('meta.last_page', 3);
        $this->assertCount(2, $response->json('data'));
    }

    public function test_show_customer(): void
    {
        $this->api('GET', '/api/v1/customers/'.$this->customer->id, $this->adminToken)
            ->assertOk()
            ->assertJsonPath('data.name', 'شركة النور للتجارة')
            ->assertJsonPath('data.city', 'الرياض');
    }

    public function test_show_missing_customer_returns_404(): void
    {
        $this->api('GET', '/api/v1/customers/999999', $this->adminToken)->assertStatus(404);
    }

    public function test_create_customer_happy_path(): void
    {
        $response = $this->api('POST', '/api/v1/customers', $this->adminToken, [
            'name' => 'شركة المثال للتجارة',
            'phone' => '0111111111',
            'city' => 'الرياض',
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.name', 'شركة المثال للتجارة');
        $this->assertDatabaseHas('customers', ['name' => 'شركة المثال للتجارة']);
    }

    public function test_create_customer_validation_error_422_with_arabic_and_english(): void
    {
        $response = $this->api('POST', '/api/v1/customers', $this->adminToken, [
            'email' => 'not-an-email',
        ]);

        $response->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonPath('error.code', 'validation_error');
        $this->assertArrayHasKey('name', $response->json('error.errors'));
        $this->assertArrayHasKey('email', $response->json('error.errors'));
        $this->assertArrayHasKey('name', $response->json('error.errors_en'));
        $this->assertStringContainsString('مطلوب', $response->json('error.errors.name')[0]);
        $this->assertStringContainsString('required', $response->json('error.errors_en.name')[0]);
    }

    public function test_update_customer(): void
    {
        $this->api('PUT', '/api/v1/customers/'.$this->customer->id, $this->adminToken, [
            'city' => 'جدة',
        ])->assertOk()->assertJsonPath('data.city', 'جدة');

        $this->assertEquals('جدة', $this->customer->fresh()->city);
    }

    /* ================= المنتجات والمخزون ================= */

    public function test_list_products_includes_stock_levels(): void
    {
        $response = $this->api('GET', '/api/v1/products?q=ماوس', $this->adminToken);

        $response->assertOk();
        $this->assertCount(1, $response->json('data'));
        $response->assertJsonPath('data.0.name', 'ماوس لاسلكي')
            ->assertJsonPath('data.0.stock_by_warehouse.0.warehouse_id', 1);
        $this->assertEquals($this->mouseStock, $response->json('data.0.stock_total'));
        $this->assertEquals($this->mouseStock, $response->json('data.0.stock_by_warehouse.0.quantity'));
    }

    public function test_show_product(): void
    {
        $response = $this->api('GET', '/api/v1/products/'.$this->mouse->id, $this->adminToken);
        $response->assertOk()->assertJsonPath('data.sku', $this->mouse->sku);
        $this->assertEqualsWithDelta(79.0, $response->json('data.sale_price'), 0.001);
    }

    public function test_stock_levels_endpoint(): void
    {
        $response = $this->api('GET', '/api/v1/stock?product_id='.$this->mouse->id, $this->adminToken);

        $response->assertOk();
        $this->assertCount(2, $response->json('data')); // مستودعان
        $this->assertEquals($this->mouseStock, $response->json('data.0.quantity'));
        $this->assertEquals(0, $response->json('data.1.quantity'));
    }

    public function test_stock_movements_endpoint(): void
    {
        $response = $this->api('GET', '/api/v1/stock/movements?product_id='.$this->mouse->id.'&type=in', $this->adminToken);

        $response->assertOk();
        $this->assertNotEmpty($response->json('data'));
        $this->assertEquals('in', $response->json('data.0.type'));
        $this->assertEquals(50, $response->json('data.0.quantity'));
    }

    /* ================= الفواتير ================= */

    public function test_create_invoice_totals_with_vat(): void
    {
        $response = $this->api('POST', '/api/v1/invoices', $this->adminToken, $this->invoicePayload());

        $response->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.status', 'draft');
        $this->assertEqualsWithDelta(158.0, $response->json('data.subtotal'), 0.001);
        $this->assertEqualsWithDelta(0.0, $response->json('data.discount_amount'), 0.001);
        $this->assertEqualsWithDelta(23.7, $response->json('data.vat_amount'), 0.001);
        $this->assertEqualsWithDelta(181.7, $response->json('data.total'), 0.001);
    }

    public function test_create_invoice_with_manual_discount_resolves_totals(): void
    {
        $payload = $this->invoicePayload();
        $payload['lines'][0]['quantity'] = 1;
        $payload['lines'][0]['discount_percent'] = 10;

        $response = $this->api('POST', '/api/v1/invoices', $this->adminToken, $payload);
        $response->assertStatus(201);
        $this->assertEqualsWithDelta(79.0, $response->json('data.subtotal'), 0.001);
        $this->assertEqualsWithDelta(7.9, $response->json('data.discount_amount'), 0.001);
        $this->assertEqualsWithDelta(10.67, $response->json('data.vat_amount'), 0.001);
        $this->assertEqualsWithDelta(81.77, $response->json('data.total'), 0.001);
    }

    public function test_create_invoice_validation_error_422(): void
    {
        $this->api('POST', '/api/v1/invoices', $this->adminToken, [
            'customer_id' => $this->customer->id,
            'date' => '2026-12-05',
            'lines' => [],
        ])->assertStatus(422)
            ->assertJsonPath('error.code', 'validation_error');
    }

    public function test_issue_invoice_via_api_posts_journals_stock_and_zatca(): void
    {
        $invoiceId = $this->api('POST', '/api/v1/invoices', $this->adminToken, $this->invoicePayload())
            ->json('data.id');

        $response = $this->api('POST', '/api/v1/invoices/'.$invoiceId.'/issue', $this->adminToken);

        $response->assertOk()
            ->assertJsonPath('data.status', 'issued')
            ->assertJsonPath('data.has_zatca_qr', true);

        $invoice = Invoice::find($invoiceId);
        $this->assertEquals('issued', $invoice->status);
        $this->assertNotNull($invoice->zatca_qr);
        $this->assertEquals($this->mouseStock - 2, $this->mouse->fresh()->currentStock(1));

        $entries = JournalEntry::where('reference_type', 'invoice')
            ->where('reference_id', $invoiceId)->get();
        $this->assertNotEmpty($entries);
        foreach ($entries as $entry) {
            $this->assertEqualsWithDelta($entry->totalDebit(), $entry->totalCredit(), 0.001);
        }
    }

    public function test_record_payment_via_api_updates_invoice_and_posts_journal(): void
    {
        $invoiceId = $this->api('POST', '/api/v1/invoices', $this->adminToken, $this->invoicePayload())
            ->json('data.id');
        $this->api('POST', '/api/v1/invoices/'.$invoiceId.'/issue', $this->adminToken)->assertOk();

        $response = $this->api('POST', '/api/v1/invoices/'.$invoiceId.'/payments', $this->adminToken, [
            'amount' => 181.7,
            'method' => 'cash',
            'reference' => 'سند قبض 12',
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('data.invoice.status', 'paid')
            ->assertJsonPath('data.invoice.paid_amount', 181.7)
            ->assertJsonPath('data.payment.amount', 181.7);

        $this->assertDatabaseHas('invoice_payments', [
            'invoice_id' => $invoiceId, 'amount' => 181.7, 'method' => 'cash',
        ]);
    }

    public function test_overpayment_via_api_returns_422(): void
    {
        $invoiceId = $this->api('POST', '/api/v1/invoices', $this->adminToken, $this->invoicePayload())
            ->json('data.id');
        $this->api('POST', '/api/v1/invoices/'.$invoiceId.'/issue', $this->adminToken)->assertOk();

        $this->api('POST', '/api/v1/invoices/'.$invoiceId.'/payments', $this->adminToken, [
            'amount' => 200,
            'method' => 'cash',
        ])->assertStatus(422)
            ->assertJsonPath('error.code', 'invalid_payment');
    }

    public function test_list_invoices_filter_by_status(): void
    {
        $response = $this->api('GET', '/api/v1/invoices?status=draft', $this->adminToken);

        $response->assertOk();
        foreach ($response->json('data') as $row) {
            $this->assertEquals('draft', $row['status']);
        }
    }

    /* ================= الموظفون ================= */

    public function test_list_employees(): void
    {
        $response = $this->api('GET', '/api/v1/employees', $this->adminToken);

        $response->assertOk()
            ->assertJsonPath('meta.total', 6);
        $names = collect($response->json('data'))->pluck('name')->all();
        $this->assertContains('أحمد محمد العتيبي', $names);
    }

    public function test_show_employee_includes_gross_salary(): void
    {
        $employee = \App\Models\Employee::where('name', 'أحمد محمد العتيبي')->firstOrFail();

        $response = $this->api('GET', '/api/v1/employees/'.$employee->id, $this->adminToken);
        $response->assertOk()->assertJsonPath('data.department_name', 'المبيعات');
        $this->assertEqualsWithDelta(9000.0, $response->json('data.basic_salary'), 0.001);
        $this->assertEqualsWithDelta(1500.0, $response->json('data.allowances'), 0.001);
        $this->assertEqualsWithDelta(10500.0, $response->json('data.gross_salary'), 0.001);
    }

    /* ================= حد الطلبات ================= */

    public function test_rate_limit_returns_429_after_60_requests(): void
    {
        ['plain' => $plain] = ApiToken::createFor(
            User::where('email', 'admin@baraaapps.com')->first(), 'حد الطلبات'
        );

        for ($i = 0; $i < 60; $i++) {
            $this->api('GET', '/api/v1/customers', $plain)->assertOk();
        }

        $this->api('GET', '/api/v1/customers', $plain)
            ->assertStatus(429)
            ->assertJsonPath('error.code', 'rate_limited');
    }
}
