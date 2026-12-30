<?php

namespace App\Domain\Products;

/** GS1 GTIN-8/12/13/14 check digit validation (the barcode on a pack). */
final class Gtin
{
    public static function isValid(string $gtin): bool
    {
        if (! preg_match('/^(\d{8}|\d{12}|\d{13}|\d{14})$/', $gtin)) {
            return false;
        }
        $digits = array_map('intval', str_split(str_pad($gtin, 14, '0', STR_PAD_LEFT)));
        $check = array_pop($digits);
        $sum = 0;
        foreach ($digits as $i => $d) {
            $sum += $d * ($i % 2 === 0 ? 3 : 1);
        }

        return (10 - $sum % 10) % 10 === $check;
    }
}
