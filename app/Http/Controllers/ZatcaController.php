<?php

namespace App\Http\Controllers;

use App\Services\ZatcaService;
use Illuminate\Support\Carbon;

/**
 * ZATCA demo: renders a sample e-invoice with its QR code for the
 * demo company from config/erp.php.
 */
class ZatcaController extends Controller
{
    public function example(ZatcaService $zatca)
    {
        $company = config('erp.company');

        // Sample invoice: net 1,000.00 SAR + 15% VAT = 1,150.00 SAR.
        $subtotal = 1000.00;
        $vatAmount = round($subtotal * 0.15, 2);
        $total = round($subtotal + $vatAmount, 2);

        $timestamp = Carbon::now()->toIso8601String();

        $tlv = $zatca->tlv(
            $company['name'],
            $company['vat_number'],
            $timestamp,
            $total,
            $vatAmount
        );

        return view('zatca.example', [
            'company' => $company,
            'invoiceNumber' => 'INV-'.now()->format('Y').'-0001',
            'date' => now()->format('Y-m-d'),
            'subtotal' => $subtotal,
            'vatAmount' => $vatAmount,
            'total' => $total,
            'timestamp' => $timestamp,
            'tlv' => $tlv,
            'qrSvg' => $zatca->qrSvg($tlv),
        ]);
    }
}
