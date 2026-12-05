<?php

namespace Tests\Unit;

use App\Models\SupplierBill;
use App\Services\PurchaseService;
use PHPUnit\Framework\TestCase;

class PurchaseTotalsTest extends TestCase
{
    private PurchaseService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new PurchaseService();
    }

    public function test_totals_apply_15_percent_vat(): void
    {
        $totals = $this->service->totals([
            ['quantity' => 2, 'unit_price' => 1000.00],
            ['quantity' => 3, 'unit_price' => 500.00],
        ]);

        $this->assertSame(3500.00, $totals['subtotal']);
        $this->assertSame(525.00, $totals['vat']);
        $this->assertSame(4025.00, $totals['total']);
    }

    public function test_totals_round_each_line_and_vat_to_two_decimals(): void
    {
        $totals = $this->service->totals([
            ['quantity' => 3, 'unit_price' => 33.33],
        ]);

        // 3 × 33.33 = 99.99 ; VAT 15% = 14.9985 -> 15.00 ; total 114.99
        $this->assertSame(99.99, $totals['subtotal']);
        $this->assertSame(15.00, $totals['vat']);
        $this->assertSame(114.99, $totals['total']);
    }

    public function test_totals_respect_per_line_vat_rate(): void
    {
        $totals = $this->service->totals([
            ['quantity' => 1, 'unit_price' => 1000.00, 'vat_rate' => 0],
            ['quantity' => 1, 'unit_price' => 1000.00, 'vat_rate' => 15],
        ]);

        $this->assertSame(2000.00, $totals['subtotal']);
        $this->assertSame(150.00, $totals['vat']);
        $this->assertSame(2150.00, $totals['total']);
    }

    public function test_totals_of_empty_lines_are_zero(): void
    {
        $totals = $this->service->totals([]);

        $this->assertSame(0.0, $totals['subtotal']);
        $this->assertSame(0.0, $totals['vat']);
        $this->assertSame(0.0, $totals['total']);
    }

    public function test_bill_remaining_is_total_minus_paid(): void
    {
        $bill = new SupplierBill(['total' => 4025.00, 'paid_amount' => 1000.00]);

        $this->assertSame(3025.00, $bill->remaining());
    }

    public function test_bill_remaining_is_zero_when_fully_paid(): void
    {
        $bill = new SupplierBill(['total' => 1150.00, 'paid_amount' => 1150.00]);

        $this->assertSame(0.0, $bill->remaining());
    }
}
