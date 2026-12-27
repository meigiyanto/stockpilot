<?php

namespace Tests\Unit;

use App\Support\DecimalMath;
use OverflowException;
use PHPUnit\Framework\TestCase;

class DecimalMathTest extends TestCase
{
    public function test_zero_decimal_precision_accepts_whole_numbers_and_zero_fractional_padding(): void
    {
        $this->assertSame('10', DecimalMath::toScaledUnits('10', 0, '999999999999')->toString());
        $this->assertSame('10', DecimalMath::formatLocalizedTrimmed('10.0000', 0, '999999999999'));
        $this->assertSame('0', DecimalMath::toScaledUnits('0.000000', 0, '999999999999')->toString());
    }

    public function test_zero_decimal_precision_rejects_non_zero_fractional_input(): void
    {
        $this->expectException(OverflowException::class);

        DecimalMath::toScaledUnits('10.0001', 0, '999999999999');
    }

    public function test_accepts_excess_trailing_zeroes_beyond_requested_precision(): void
    {
        $this->assertSame('0', DecimalMath::toScaledUnits('0.000000', 2, '999999999999999')->toString());
        $this->assertSame('123', DecimalMath::toScaledUnits('1.230000', 2, '999999999999999')->toString());
        $this->assertSame('100', DecimalMath::toScaledUnits('1.000000', 2, '999999999999999')->toString());
    }

    public function test_rejects_non_zero_digits_beyond_requested_precision(): void
    {
        $this->expectException(OverflowException::class);

        DecimalMath::toScaledUnits('1.230001', 2, '999999999999999');
    }

    public function test_inventory_quantity_formatting_removes_only_trailing_zeroes(): void
    {
        $this->assertSame('10,5', DecimalMath::formatLocalizedTrimmed('10.5000', 1, '999999999999'));
        $this->assertSame('2,25', DecimalMath::formatLocalizedTrimmed('2.2500', 2, '999999999999'));
    }
}
