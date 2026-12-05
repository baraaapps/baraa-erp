<?php

namespace Tests\Unit;

use App\Services\InvoiceService;
use PHPUnit\Framework\TestCase;

class PricingTotalsTest extends TestCase
{
    protected InvoiceService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new InvoiceService();
    }

    public function test_totals_with_line_discount_percent(): void
    {
        // 2 × 100 = 200 إجمالي قبل الخصم؛ خصم 10% = 20؛ صافي 180؛
        // ضريبة 15% على المخصوم = 27؛ الإجمالي 207.
        $totals = $this->service->totals([
            ['quantity' => 2, 'unit_price' => 100.00, 'discount_percent' => 10],
        ]);

        $this->assertSame(200.00, $totals['subtotal']);
        $this->assertSame(20.00, $totals['discount']);
        $this->assertSame(27.00, $totals['vat']);
        $this->assertSame(207.00, $totals['total']);
    }

    public function test_totals_mix_discounted_and_full_price_lines(): void
    {
        // سطر مخصوم: 1 × 1000 بخصم 5% = 950 صافي + 142.50 ضريبة.
        // سطر كامل: 1 × 200 = 200 صافي + 30 ضريبة.
        $totals = $this->service->totals([
            ['quantity' => 1, 'unit_price' => 1000.00, 'discount_percent' => 5],
            ['quantity' => 1, 'unit_price' => 200.00],
        ]);

        $this->assertSame(1200.00, $totals['subtotal']);
        $this->assertSame(50.00, $totals['discount']);
        $this->assertSame(172.50, $totals['vat']);
        $this->assertSame(1322.50, $totals['total']);
    }

    public function test_totals_without_discount_unchanged_and_discount_zero(): void
    {
        $totals = $this->service->totals([
            ['quantity' => 2, 'unit_price' => 100.00],
            ['quantity' => 1, 'unit_price' => 50.00],
        ]);

        $this->assertSame(250.00, $totals['subtotal']);
        $this->assertSame(0.0, $totals['discount']);
        $this->assertSame(37.50, $totals['vat']);
        $this->assertSame(287.50, $totals['total']);
    }

    public function test_totals_with_full_discount_is_zero(): void
    {
        $totals = $this->service->totals([
            ['quantity' => 3, 'unit_price' => 100.00, 'discount_percent' => 100],
        ]);

        $this->assertSame(300.00, $totals['subtotal']);
        $this->assertSame(300.00, $totals['discount']);
        $this->assertSame(0.0, $totals['vat']);
        $this->assertSame(0.0, $totals['total']);
    }

    public function test_vat_computed_on_discounted_amount_per_line(): void
    {
        // سطر: 10 × 79 = 790؛ خصم 5% = 39.50؛ صافي 750.50؛
        // الضريبة 750.50 × 15% = 112.575 → 112.58.
        $totals = $this->service->totals([
            ['quantity' => 10, 'unit_price' => 79.00, 'discount_percent' => 5],
        ]);

        $this->assertSame(790.00, $totals['subtotal']);
        $this->assertSame(39.50, $totals['discount']);
        $this->assertSame(112.58, $totals['vat']);
        $this->assertSame(863.08, $totals['total']);
    }
}
