<?php

namespace Tests\Unit;

use App\Services\InvoiceService;
use PHPUnit\Framework\TestCase;

class InvoiceTotalsTest extends TestCase
{
    protected InvoiceService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new InvoiceService();
    }

    public function test_totals_with_two_lines_and_15_percent_vat(): void
    {
        $totals = $this->service->totals([
            ['quantity' => 2, 'unit_price' => 100.00],
            ['quantity' => 1, 'unit_price' => 50.00],
        ]);

        $this->assertSame(250.00, $totals['subtotal']);
        $this->assertSame(37.50, $totals['vat']);
        $this->assertSame(287.50, $totals['total']);
    }

    public function test_totals_rounding(): void
    {
        // 3 × 33.33 = 99.99 صافي، الضريبة 99.99 × 15% = 14.9985 → 15.00
        $totals = $this->service->totals([
            ['quantity' => 3, 'unit_price' => 33.33],
        ]);

        $this->assertSame(99.99, $totals['subtotal']);
        $this->assertSame(15.00, $totals['vat']);
        $this->assertSame(114.99, $totals['total']);
    }

    public function test_totals_with_custom_vat_rate_per_line(): void
    {
        $totals = $this->service->totals([
            ['quantity' => 1, 'unit_price' => 100.00, 'vat_rate' => 15],
            ['quantity' => 1, 'unit_price' => 200.00, 'vat_rate' => 0],
        ]);

        $this->assertSame(300.00, $totals['subtotal']);
        $this->assertSame(15.00, $totals['vat']);
        $this->assertSame(315.00, $totals['total']);
    }

    public function test_totals_with_no_lines_is_zero(): void
    {
        $totals = $this->service->totals([]);

        $this->assertSame(0.0, $totals['subtotal']);
        $this->assertSame(0.0, $totals['vat']);
        $this->assertSame(0.0, $totals['total']);
    }

    public function test_vat_is_computed_per_line_not_on_rounded_subtotal(): void
    {
        // سطران بصافي 0.03 لكل منهما: ضريبة كل سطر 0.00 (0.0045→0.00)
        // فيكون الإجمالي 0.00 وليس 0.01 لو حُسبت على المجموع 0.06.
        $totals = $this->service->totals([
            ['quantity' => 1, 'unit_price' => 0.03],
            ['quantity' => 1, 'unit_price' => 0.03],
        ]);

        $this->assertSame(0.06, $totals['subtotal']);
        $this->assertSame(0.00, $totals['vat']);
        $this->assertSame(0.06, $totals['total']);
    }
}
