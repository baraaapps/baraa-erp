<?php

namespace Tests\Unit;

use App\Services\VatService;
use Tests\TestCase;

class VatTest extends TestCase
{
    public function test_vat_on_default_rate(): void
    {
        $this->assertSame(150.0, VatService::vatOn(1000));
        $this->assertSame(0.0, VatService::vatOn(0));
    }

    public function test_vat_on_rounding(): void
    {
        // 333.33 * 15% = 49.9995 -> 50.00
        $this->assertSame(50.0, VatService::vatOn(333.33));
        // 99.99 * 15% = 14.9985 -> 15.00
        $this->assertSame(15.0, VatService::vatOn(99.99));
    }

    public function test_vat_on_custom_rate(): void
    {
        $this->assertSame(50.0, VatService::vatOn(1000, 5.0));
    }

    public function test_gross(): void
    {
        $this->assertSame(1150.0, VatService::gross(1000));
        $this->assertSame(383.33, VatService::gross(333.33));
    }

    public function test_net_from_gross(): void
    {
        $this->assertSame(1000.0, VatService::netFromGross(1150));
        $this->assertSame(86.96, VatService::netFromGross(100));
        // Round-trip: gross(net) -> netFromGross == net (within rounding).
        $this->assertSame(333.33, VatService::netFromGross(VatService::gross(333.33)));
    }
}
