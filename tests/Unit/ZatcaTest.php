<?php

namespace Tests\Unit;

use App\Services\ZatcaService;
use Tests\TestCase;

class ZatcaTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->zatca = new ZatcaService();
    }

    /** Decode a base64 TLV string back into [tag => value] pairs. */
    protected function parseTlv(string $base64): array
    {
        $binary = base64_decode($base64, true);
        $this->assertNotFalse($binary);

        $fields = [];
        $offset = 0;
        $len = strlen($binary);
        while ($offset < $len) {
            $tag = ord($binary[$offset]);
            $length = ord($binary[$offset + 1]);
            $fields[$tag] = substr($binary, $offset + 2, $length);
            $offset += 2 + $length;
        }

        return $fields;
    }

    public function test_tlv_round_trip_values_match(): void
    {
        $tlv = $this->zatca->tlv(
            'شركة براعة للتجارة',
            '300000000000003',
            '2026-12-05T13:58:00+03:00',
            1150.00,
            150.00
        );

        $fields = $this->parseTlv($tlv);

        $this->assertSame('شركة براعة للتجارة', $fields[1]);
        $this->assertSame('300000000000003', $fields[2]);
        $this->assertSame('2026-12-05T13:58:00+03:00', $fields[3]);
        $this->assertSame('1150.00', $fields[4]);
        $this->assertSame('150.00', $fields[5]);
    }

    public function test_tlv_length_bytes_are_utf8_byte_lengths_for_arabic(): void
    {
        $seller = 'شركة براعة للتجارة'; // 18 chars = 34 UTF-8 bytes (16 Arabic letters × 2 + 2 spaces)
        $this->assertSame(34, strlen($seller)); // bytes, not characters
        $this->assertSame(18, mb_strlen($seller, 'UTF-8')); // characters — must NOT be used as length

        $tlv = $this->zatca->tlv($seller, '300000000000003', '2026-12-05T00:00:00+03:00', 100.00, 13.04);
        $binary = base64_decode($tlv, true);

        // Tag 1 at offset 0, length byte at offset 1 must be 34 (bytes), not 18 (chars).
        $this->assertSame(1, ord($binary[0]));
        $this->assertSame(34, ord($binary[1]));

        // Whole string must parse cleanly to the end with no leftover bytes.
        $fields = $this->parseTlv($tlv);
        $this->assertSame($seller, $fields[1]);
        $this->assertCount(5, $fields);
    }

    public function test_tlv_amounts_always_two_decimals(): void
    {
        $fields = $this->parseTlv($this->zatca->tlv('Test', '123', '2026-12-05T00:00:00+03:00', 100, 15));

        $this->assertSame('100.00', $fields[4]);
        $this->assertSame('15.00', $fields[5]);
    }

    public function test_qr_svg_returns_svg_markup(): void
    {
        $tlv = $this->zatca->tlv('شركة براعة للتجارة', '300000000000003', '2026-12-05T00:00:00+03:00', 1150.00, 150.00);
        $svg = $this->zatca->qrSvg($tlv);

        // simple-qrcode is installed, so a real SVG is expected.
        $this->assertNotSame('', $svg);
        $this->assertStringContainsString('<svg', $svg);
        $this->assertStringContainsString('</svg>', $svg);
    }
}
