<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Customer;
use App\Models\DiscountRule;
use App\Models\Invoice;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\PriceList;
use App\Models\PriceListItem;
use App\Models\Product;
use App\Models\Promotion;
use App\Models\Quotation;
use App\Models\User;
use App\Services\PosService;
use App\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PricingFlowTest extends TestCase
{
    use RefreshDatabase;

    protected Product $laptop;

    protected Product $mouse;

    protected Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\AccountingSeeder::class);
        $this->seed(\Database\Seeders\InventorySeeder::class);

        $this->laptop = Product::where('name', 'لابتوب HP 250')->firstOrFail();
        $this->mouse = Product::where('name', 'ماوس لاسلكي')->firstOrFail();
        $this->customer = Customer::create(['name' => 'شركة النور للتجارة', 'city' => 'الرياض']);
    }

    protected function makeList(array $prices): PriceList
    {
        $list = PriceList::create(['name' => 'أسعار الجملة']);
        foreach ($prices as $productId => $price) {
            PriceListItem::create(['price_list_id' => $list->id, 'product_id' => $productId, 'price' => $price]);
        }

        return $list;
    }

    protected function assignList(PriceList $list): void
    {
        $this->customer->price_list_id = $list->id;
        $this->customer->save();
        $this->customer->refresh();
    }

    /* ================= الصفحات والإنشاء عبر HTTP ================= */

    public function test_pricing_pages_return_200(): void
    {
        $this->get(route('pricing.price-lists'))->assertOk()->assertSee('قوائم الأسعار');
        $this->get(route('pricing.price-lists.create'))->assertOk()->assertSee('قائمة أسعار جديدة');
        $this->get(route('pricing.discount-rules'))->assertOk()->assertSee('قواعد الخصم');
        $this->get(route('pricing.promotions'))->assertOk()->assertSee('العروض الترويجية');
    }

    public function test_create_price_list_and_item_via_http(): void
    {
        $this->post(route('pricing.price-lists.store'), [
            'name' => 'أسعار الجملة', 'description' => 'لعملاء الجملة',
        ])->assertRedirect();

        $list = PriceList::where('name', 'أسعار الجملة')->firstOrFail();

        $this->post(route('pricing.price-lists.items.store', $list), [
            'product_id' => $this->laptop->id, 'price' => 2700,
        ])->assertRedirect(route('pricing.price-lists.show', $list));

        $this->assertDatabaseHas('price_list_items', [
            'price_list_id' => $list->id, 'product_id' => $this->laptop->id, 'price' => 2700,
        ]);

        $this->get(route('pricing.price-lists.show', $list))
            ->assertOk()->assertSee('لابتوب HP 250')->assertSee('2,700.00');
    }

    public function test_create_discount_rule_and_promotion_via_http(): void
    {
        $this->post(route('pricing.discount-rules.store'), [
            'name' => 'خصم العميل 5%', 'type' => 'customer_percent',
            'customer_id' => $this->customer->id, 'percent' => 5,
        ])->assertRedirect(route('pricing.discount-rules'));
        $this->assertDatabaseHas('discount_rules', ['name' => 'خصم العميل 5%', 'percent' => 5]);

        $this->post(route('pricing.promotions.store'), [
            'name' => 'خصم ديسمبر', 'percent' => 10,
            'start_date' => now()->format('Y-m-d'),
            'end_date' => now()->addDays(30)->format('Y-m-d'),
            'product_id' => null,
        ])->assertRedirect(route('pricing.promotions'));
        $this->assertDatabaseHas('promotions', ['name' => 'خصم ديسمبر', 'percent' => 10]);
    }

    public function test_assign_price_list_to_customer_via_http(): void
    {
        $list = $this->makeList([$this->laptop->id => 2700]);

        $this->post(route('sales.customers.assign-price-list', $this->customer), [
            'price_list_id' => $list->id,
        ])->assertRedirect(route('sales.customers'));

        $this->assertSame($list->id, $this->customer->fresh()->price_list_id);

        // إزالة القائمة (السعر القياسي).
        $this->post(route('sales.customers.assign-price-list', $this->customer), [
            'price_list_id' => null,
        ])->assertRedirect(route('sales.customers'));
        $this->assertNull($this->customer->fresh()->price_list_id);
    }

    public function test_customer_prices_json_endpoint(): void
    {
        $list = $this->makeList([$this->laptop->id => 2700]);
        $this->assignList($list);

        $response = $this->getJson(route('pricing.customer-prices', $this->customer))->assertOk();
        $data = $response->json();
        $this->assertSame($list->id, $data['price_list_id']);
        $this->assertSame(2700.0, (float) $data['prices'][(string) $this->laptop->id]);
        $this->assertSame(79.0, (float) $data['prices'][(string) $this->mouse->id]); // غير مسعَّر في القائمة
    }

    /* ================= الفواتير مع الأسعار والخصومات ================= */

    public function test_invoice_uses_customer_price_list_when_unit_price_empty(): void
    {
        $list = $this->makeList([$this->laptop->id => 2700]);
        $this->assignList($list);

        $response = $this->post(route('sales.invoices.store'), [
            'customer_id' => $this->customer->id,
            'date' => now()->format('Y-m-d'),
            'lines' => [
                ['description' => 'لابتوب HP 250', 'product_id' => $this->laptop->id, 'quantity' => 1, 'unit_price' => '', 'vat_rate' => 15],
            ],
        ]);

        $invoice = Invoice::firstOrFail();
        $response->assertRedirect(route('sales.invoices.show', $invoice));

        $line = $invoice->lines->first();
        $this->assertSame(2700.0, (float) $line->unit_price);
        $this->assertSame(2700.00, (float) $invoice->subtotal);
        $this->assertSame(0.0, (float) $invoice->discount_amount);
        $this->assertSame(405.00, (float) $invoice->vat_amount);
        $this->assertSame(3105.00, (float) $invoice->total);
    }

    public function test_invoice_totals_with_quantity_tier_discount(): void
    {
        DiscountRule::create([
            'name' => 'شريحة الماوس 5%', 'type' => 'quantity_tier',
            'product_id' => $this->mouse->id, 'min_quantity' => 10, 'percent' => 5,
        ]);

        $this->post(route('sales.invoices.store'), [
            'customer_id' => $this->customer->id,
            'date' => now()->format('Y-m-d'),
            'lines' => [
                ['description' => 'ماوس لاسلكي', 'product_id' => $this->mouse->id, 'quantity' => 10, 'unit_price' => 79, 'vat_rate' => 15],
            ],
        ]);

        $invoice = Invoice::firstOrFail();
        $line = $invoice->lines->first();

        // 10 × 79 = 790 قبل الخصم؛ خصم 5% = 39.50؛ صافي 750.50؛
        // ضريبة 112.58؛ الإجمالي 863.08.
        $this->assertSame(790.00, (float) $invoice->subtotal);
        $this->assertSame(39.50, (float) $invoice->discount_amount);
        $this->assertSame(112.58, (float) $invoice->vat_amount);
        $this->assertSame(863.08, (float) $invoice->total);
        $this->assertSame(5.0, (float) $line->discount_percent);
        $this->assertSame(39.50, (float) $line->discount_amount);
        $this->assertSame(750.50, (float) $line->line_total);

        $this->get(route('sales.invoices.show', $invoice))
            ->assertOk()
            ->assertSee('إجمالي الخصم')
            ->assertSee('الصافي بعد الخصم')
            ->assertSee('863.08');
    }

    public function test_issue_posts_journals_on_discounted_amounts(): void
    {
        DiscountRule::create([
            'name' => 'شريحة الماوس 5%', 'type' => 'quantity_tier',
            'product_id' => $this->mouse->id, 'min_quantity' => 10, 'percent' => 5,
        ]);

        $this->post(route('sales.invoices.store'), [
            'customer_id' => $this->customer->id,
            'date' => now()->format('Y-m-d'),
            'lines' => [
                ['description' => 'ماوس لاسلكي', 'product_id' => $this->mouse->id, 'quantity' => 10, 'unit_price' => 79, 'vat_rate' => 15],
            ],
        ]);
        $invoice = Invoice::firstOrFail();

        $this->post(route('sales.invoices.issue', $invoice))->assertRedirect(route('sales.invoices.show', $invoice));
        $this->assertSame('issued', $invoice->fresh()->status);

        // قيد المبيعات: مدين العملاء 863.08 / دائن الإيرادات 750.50 (الصافي
        // بعد الخصم — لا 790) / دائن الضريبة 112.58. والقيد متوازن.
        $entryIds = JournalEntry::where('reference_type', 'invoice')
            ->where('reference_id', $invoice->id)->pluck('id');
        $byAccount = JournalLine::whereIn('journal_entry_id', $entryIds)
            ->join('accounts', 'journal_lines.account_id', '=', 'accounts.id')
            ->selectRaw('accounts.code, SUM(journal_lines.debit) as debit, SUM(journal_lines.credit) as credit')
            ->groupBy('accounts.code')->get()->keyBy('code');

        $this->assertSame(863.08, (float) $byAccount['1030']->debit);
        $this->assertSame(750.50, (float) $byAccount['4010']->credit);
        $this->assertSame(112.58, (float) $byAccount['2020']->credit);

        $totalDebit = (float) JournalLine::whereIn('journal_entry_id', $entryIds)->sum('debit');
        $totalCredit = (float) JournalLine::whereIn('journal_entry_id', $entryIds)->sum('credit');
        $this->assertSame($totalDebit, $totalCredit);
    }

    public function test_return_of_discounted_line_refunds_discounted_price(): void
    {
        DiscountRule::create([
            'name' => 'شريحة الماوس 5%', 'type' => 'quantity_tier',
            'product_id' => $this->mouse->id, 'min_quantity' => 10, 'percent' => 5,
        ]);

        $this->post(route('sales.invoices.store'), [
            'customer_id' => $this->customer->id,
            'date' => now()->format('Y-m-d'),
            'lines' => [
                ['description' => 'ماوس لاسلكي', 'product_id' => $this->mouse->id, 'quantity' => 10, 'unit_price' => 79, 'vat_rate' => 15],
            ],
        ]);
        $invoice = Invoice::firstOrFail();
        $this->post(route('sales.invoices.issue', $invoice))->assertRedirect();

        $line = $invoice->lines->first();
        $stockBefore = app(StockService::class)->currentStock($this->mouse->id, 1);

        $this->post(route('sales.returns.store'), [
            'invoice_id' => $invoice->id,
            'date' => now()->format('Y-m-d'),
            'lines' => [['invoice_line_id' => $line->id, 'quantity' => 1]],
        ])->assertRedirect();

        // ماوس واحد بعد الخصم: 79 × 95% = 75.05 صافي + 11.26 ضريبة = 86.31
        // (لا 79 + 11.85 = 90.85 بسعر القائمة).
        $return = $invoice->fresh()->returns->firstOrFail();
        $this->assertSame(75.05, (float) $return->subtotal);
        $this->assertSame(11.26, (float) $return->vat_amount);
        $this->assertSame(86.31, (float) $return->total);
        $this->assertSame(86.31, (float) $invoice->fresh()->returned_amount);

        $returnLine = $return->lines->first();
        $this->assertSame(75.05, (float) $returnLine->unit_price);
        $this->assertSame(5.0, (float) $returnLine->discount_percent);
        $this->assertSame(75.05, (float) $returnLine->line_total);

        $this->assertSame($stockBefore + 1, app(StockService::class)->currentStock($this->mouse->id, 1));
    }

    public function test_pos_sale_uses_price_list_and_promotion(): void
    {
        $list = $this->makeList([$this->laptop->id => 2700]);
        $this->assignList($list);
        Promotion::create([
            'name' => 'خصم ديسمبر', 'percent' => 10,
            'start_date' => now()->subDay()->format('Y-m-d'),
            'end_date' => now()->addDays(30)->format('Y-m-d'),
            'product_id' => null,
        ]);

        $invoice = app(PosService::class)->completeSale(
            [['product_id' => $this->laptop->id, 'quantity' => 1]],
            $this->customer->id,
            'cash',
            3000
        );

        // سعر القائمة 2700 − خصم العرض 10% = 2430 صافي + 364.50 ضريبة.
        $this->assertSame('paid', $invoice->status);
        $this->assertSame('pos', $invoice->source);
        $line = $invoice->lines->first();
        $this->assertSame(2700.0, (float) $line->unit_price);
        $this->assertSame(10.0, (float) $line->discount_percent);
        $this->assertSame(270.00, (float) $line->discount_amount);
        $this->assertSame(2430.00, (float) $line->line_total);
        $this->assertSame(270.00, (float) $invoice->discount_amount);
        $this->assertSame(364.50, (float) $invoice->vat_amount);
        $this->assertSame(2794.50, (float) $invoice->total);
    }

    public function test_invoice_form_shows_active_promotions(): void
    {
        Promotion::create([
            'name' => 'خصم ديسمبر', 'percent' => 10,
            'start_date' => now()->subDay()->format('Y-m-d'),
            'end_date' => now()->addDays(30)->format('Y-m-d'),
            'product_id' => null,
        ]);

        $this->get(route('sales.invoices.create'))
            ->assertOk()->assertSee('عروض ترويجية سارية الآن')->assertSee('خصم ديسمبر');
    }

    public function test_quotation_uses_customer_price_list(): void
    {
        $list = $this->makeList([$this->laptop->id => 2700]);
        $this->assignList($list);

        $this->post(route('sales.quotations.store'), [
            'customer_id' => $this->customer->id,
            'date' => now()->format('Y-m-d'),
            'lines' => [
                ['description' => 'لابتوب HP 250', 'product_id' => $this->laptop->id, 'quantity' => 1, 'unit_price' => '', 'vat_rate' => 15],
            ],
        ]);

        $quotation = Quotation::firstOrFail();
        $this->assertSame(2700.0, (float) $quotation->lines->first()->unit_price);
        $this->assertSame(3105.00, (float) $quotation->total);
    }

    public function test_warehouse_user_forbidden_on_pricing_pages_and_writes(): void
    {
        $warehouse = User::where('email', 'warehouse@baraaapps.com')->firstOrFail();
        $this->actingAs($warehouse);

        $this->get(route('pricing.price-lists'))->assertForbidden();
        $this->get(route('pricing.discount-rules'))->assertForbidden();
        $this->get(route('pricing.promotions'))->assertForbidden();
        $this->post(route('pricing.price-lists.store'), ['name' => 'قائمة ممنوعة'])->assertForbidden();
        $this->assertDatabaseMissing('price_lists', ['name' => 'قائمة ممنوعة']);
    }

    public function test_sales_user_can_create_price_list(): void
    {
        $sales = User::where('email', 'sales@baraaapps.com')->firstOrFail();
        $this->actingAs($sales);

        $this->get(route('pricing.price-lists'))->assertOk();
        $this->post(route('pricing.price-lists.store'), ['name' => 'أسعار المندوب'])
            ->assertRedirect();
        $this->assertDatabaseHas('price_lists', ['name' => 'أسعار المندوب']);
    }
}
