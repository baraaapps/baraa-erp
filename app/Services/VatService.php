<?php

namespace App\Services;

class VatService
{
    public static function vatOn(float $net, float $rate = 15.0): float
    {
        return round($net * $rate / 100, 2);
    }

    public static function gross(float $net, float $rate = 15.0): float
    {
        return round($net + self::vatOn($net, $rate), 2);
    }

    public static function netFromGross(float $gross, float $rate = 15.0): float
    {
        return round($gross / (1 + $rate / 100), 2);
    }
}
