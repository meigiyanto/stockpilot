<?php

namespace App\Support;

use Brick\Math\BigDecimal;
use Brick\Math\BigInteger;
use Brick\Math\RoundingMode;
use OverflowException;

final class DecimalMath
{
    public const MAX_MONEY_MINOR = '999999999999999';

    public static function toScaledUnits(string|int|float $value, int $decimalPlaces, string|int $maxWhole): BigInteger
    {
        $value = (string) $value;

        if ($decimalPlaces < 0 || ! preg_match('/^(\d+)(?:\.(\d+))?$/D', $value, $matches)) {
            throw new OverflowException('The decimal value has an unsupported format.');
        }

        $fraction = rtrim($matches[2] ?? '', '0');

        if (strlen($fraction) > $decimalPlaces) {
            throw new OverflowException('The decimal value has an unsupported format.');
        }

        $scaled = BigDecimal::of($value)->toScale($decimalPlaces, RoundingMode::Unnecessary)->getUnscaledValue();
        $maximum = BigInteger::of($maxWhole)->multipliedBy(BigInteger::of(10)->power($decimalPlaces));

        if ($scaled->getSign() < 0 || $scaled->compareTo($maximum) > 0) {
            throw new OverflowException('The decimal value exceeds the supported limit.');
        }

        return $scaled;
    }

    public static function format(BigInteger|string|int $units, int $decimalPlaces): string
    {
        return BigDecimal::ofUnscaledValue($units, $decimalPlaces)->toScale($decimalPlaces)->toString();
    }

    public static function formatLocalized(string|int|float $value, int $decimalPlaces, string|int $maxWhole): string
    {
        $formatted = self::format(self::toScaledUnits($value, $decimalPlaces, $maxWhole), $decimalPlaces);
        [$whole, $fraction] = array_pad(explode('.', $formatted, 2), 2, '');
        $whole = preg_replace('/\\B(?=(\\d{3})+(?!\\d))/', '.', $whole);

        return $whole.($decimalPlaces > 0 ? ','.$fraction : '');
    }

    public static function formatLocalizedTrimmed(string|int|float $value, int $decimalPlaces, string|int $maxWhole): string
    {
        if ($decimalPlaces < 0 || $decimalPlaces > 4) {
            throw new OverflowException('The unit decimal precision is unsupported.');
        }

        $formatted = self::formatLocalized($value, 4, $maxWhole);

        return str_contains($formatted, ',') ? rtrim(rtrim($formatted, '0'), ',') : $formatted;
    }

    public static function formatLocalizedSigned(string|int|float $value, int $decimalPlaces, string|int $maxWhole): string
    {
        $value = (string) $value;
        $negative = str_starts_with($value, '-');
        $absolute = $negative ? substr($value, 1) : $value;

        return ($negative ? '-' : '').self::formatLocalized($absolute, $decimalPlaces, $maxWhole);
    }

    public static function formatLocalizedSignedTrimmed(string|int|float $value, int $decimalPlaces, string|int $maxWhole): string
    {
        $value = (string) $value;
        $negative = str_starts_with($value, '-');
        $absolute = $negative ? substr($value, 1) : $value;
        $formatted = self::formatLocalizedTrimmed($absolute, $decimalPlaces, $maxWhole);

        return ($negative && $formatted !== '0' ? '-' : '').$formatted;
    }

    public static function formatForInput(string $value): string
    {
        if (! preg_match('/^-?\d+(?:\.\d+)?$/D', $value)) {
            return $value;
        }

        return str_contains($value, '.') ? rtrim(rtrim($value, '0'), '.') : $value;
    }

    public static function nonNegativeDifference(string|int|float $left, string|int|float $right, int $decimalPlaces, string|int $maxWhole): string
    {
        $difference = self::toScaledUnits($left, $decimalPlaces, $maxWhole)
            ->minus(self::toScaledUnits($right, $decimalPlaces, $maxWhole));

        return self::format($difference->getSign() < 0 ? BigInteger::of(0) : $difference, $decimalPlaces);
    }

    public static function lineTotalMinor(string|int|float $quantity, string|int|float $unitPrice): BigInteger
    {
        $quantityUnits = self::toScaledUnits($quantity, 4, '999999999999');
        $unitPriceMinor = self::toScaledUnits($unitPrice, 2, '9999999999999');
        $totalMinor = $quantityUnits
            ->multipliedBy($unitPriceMinor)
            ->plus('5000')
            ->dividedBy('10000', RoundingMode::Down);

        if ($totalMinor->compareTo(self::MAX_MONEY_MINOR) > 0) {
            throw new OverflowException('The order line total exceeds the supported monetary limit.');
        }

        return $totalMinor;
    }

    public static function addMoney(BigInteger|string|int $left, BigInteger|string|int $right): BigInteger
    {
        $left = BigInteger::of($left);
        $right = BigInteger::of($right);

        if ($left->getSign() < 0 || $right->getSign() < 0) {
            throw new OverflowException('The order total cannot include a negative amount.');
        }

        $total = $left->plus($right);

        if ($total->compareTo(self::MAX_MONEY_MINOR) > 0) {
            throw new OverflowException('The order total exceeds the supported monetary limit.');
        }

        return $total;
    }

    public static function normalizeIdrAmount(string|int|float $value): string
    {
        return self::format(self::toScaledUnits($value, 2, '9999999999999'), 2);
    }
}
