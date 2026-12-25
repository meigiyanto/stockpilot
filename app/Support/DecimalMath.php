<?php

namespace App\\Support;

use OverflowException;

final class DecimalMath
{
    public const MAX_MONEY_MINOR = 999999999999999;

    public const MAX_QUANTITY_UNITS = 9999999999999999;

    public static function toScaledUnits(string|int|float $value, int $decimalPlaces, int $maxWhole): int
    {
        $value = (string) $value;

        if (! preg_match('/^\\d+(?:\\.\\d{1,'.$decimalPlaces.'})?$/D', $value)) {
            throw new OverflowException('The decimal value has an unsupported format.');
        }

        [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '');
        $whole = ltrim($whole, '0') ?: '0';

        if ((int) $whole > $maxWhole) {
            throw new OverflowException('The decimal value exceeds the supported limit.');
        }

        $factor = 10 ** $decimalPlaces;

        return ((int) $whole * $factor) + (int) str_pad($fraction, $decimalPlaces, '0');
    }

    public static function format(int $units, int $decimalPlaces): string
    {
        $factor = 10 ** $decimalPlaces;

        return intdiv($units, $factor).'.'.str_pad((string) ($units % $factor), $decimalPlaces, '0', STR_PAD_LEFT);
    }

    public static function lineTotalMinor(string|int|float $quantity, string|int|float $unitPrice): int
    {
        $quantityUnits = self::toScaledUnits($quantity, 4, 999999999999);
        $unitPriceMinor = self::toScaledUnits($unitPrice, 2, 9999999999999);
        $wholeQuantity = intdiv($quantityUnits, 10000);
        $fractionalQuantity = $quantityUnits % 10000;

        if ($unitPriceMinor > 0 && $wholeQuantity > intdiv(self::MAX_MONEY_MINOR, $unitPriceMinor)) {
            throw new OverflowException('The order line total exceeds the supported monetary limit.');
        }

        $wholeTotal = $wholeQuantity * $unitPriceMinor;
        $priceWhole = intdiv($unitPriceMinor, 10000);
        $priceRemainder = $unitPriceMinor % 10000;
        $fractionalTotal = ($fractionalQuantity * $priceWhole)
            + intdiv(($fractionalQuantity * $priceRemainder) + 5000, 10000);

        if ($fractionalTotal > self::MAX_MONEY_MINOR - $wholeTotal) {
            throw new OverflowException('The order line total exceeds the supported monetary limit.');
        }

        return $wholeTotal + $fractionalTotal;
    }

    public static function addMoney(int $left, int $right): int
    {
        if ($right < 0 || $left > self::MAX_MONEY_MINOR - $right) {
            throw new OverflowException('The order total exceeds the supported monetary limit.');
        }

        return $left + $right;
    }
}
