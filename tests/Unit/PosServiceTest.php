<?php

namespace Tests\Unit;

use App\Services\PosService;
use Tests\TestCase;

class PosServiceTest extends TestCase
{
    public function test_change_for_cash_sale(): void
    {
        // ماوس ×2 = 158 صافي + 23.70 ضريبة = 181.70؛ المستلم 200 → الباقي 18.30
        $this->assertSame(18.30, PosService::changeFor(181.70, 200.00));
    }

    public function test_change_is_zero_when_tendered_equals_total(): void
    {
        $this->assertSame(0.0, PosService::changeFor(181.70, 181.70));
    }

    public function test_change_rounds_to_two_decimals(): void
    {
        $this->assertSame(49.75, PosService::changeFor(50.25, 100.00));
        $this->assertSame(0.33, PosService::changeFor(99.67, 100.00));
    }

    public function test_pos_constants(): void
    {
        $this->assertSame('عميل نقدي', PosService::WALK_IN_NAME);
        $this->assertSame(['cash', 'card'], PosService::METHODS);
    }
}
