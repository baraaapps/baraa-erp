<?php

namespace App\Services;

use SimpleSoftwareIO\QrCode\Facades\QrCode;

/**
 * ZATCA e-invoicing (Phase 1): TLV encoding + QR code generation.
 *
 * TLV layout per ZATCA spec:
 *   tag 1 — seller name
 *   tag 2 — VAT number
 *   tag 3 — timestamp (ISO8601)
 *   tag 4 — invoice total incl. VAT (2 decimals)
 *   tag 5 — VAT amount (2 decimals)
 * Each field: 1-byte tag + 1-byte length (in BYTES) + UTF-8 value.
 * Returns base64_encode() of the concatenated binary string.
 */
class ZatcaService
{
    public function tlv(string $sellerName, string $vatNumber, string $timestamp, float $totalInclVat, float $vatAmount): string
    {
        $binary = '';
        $binary .= $this->field(1, $sellerName);
        $binary .= $this->field(2, $vatNumber);
        $binary .= $this->field(3, $timestamp);
        $binary .= $this->field(4, number_format($totalInclVat, 2, '.', ''));
        $binary .= $this->field(5, number_format($vatAmount, 2, '.', ''));

        return base64_encode($binary);
    }

    /**
     * One TLV field. strlen() counts BYTES in PHP, which is exactly what
     * ZATCA requires for multibyte (Arabic) UTF-8 values.
     */
    protected function field(int $tag, string $value): string
    {
        return chr($tag).chr(strlen($value)).$value;
    }

    /**
     * QR code SVG for a base64 TLV string. Returns '' when the
     * simple-qrcode package is unavailable so the view can fall back
     * to showing the base64 TLV text.
     */
    public function qrSvg(string $tlvBase64): string
    {
        if (! class_exists(QrCode::class)) {
            return '';
        }

        try {
            return QrCode::format('svg')->size(180)->generate($tlvBase64);
        } catch (\Throwable $e) {
            // Keep the spec behaviour (view falls back to TLV text) but
            // log the cause so a broken QR generator is not silent.
            report($e);

            return '';
        }
    }
}
