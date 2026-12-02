<?php

namespace Tests\Unit\Support;

use App\Rules\SafeLabel;
use App\Support\Money;
use InvalidArgumentException;
use Tests\TestCase;

/**
 * Money is DECIMAL(12,2) strings handled without floats; labels typed by
 * administrators are safe to export later.
 */
class MoneyTest extends TestCase
{
    public function test_valid_amounts(): void
    {
        foreach (['0', '0.00', '5', '500', '500.5', '500.50', '9999999999.99', ' 100 '] as $amount) {
            $this->assertTrue(Money::isValid($amount), $amount);
        }
    }

    public function test_invalid_amounts(): void
    {
        foreach (['', '-1', '-0.01', '1.234', '1e3', '1,000', '10000000000', '₹100', 'abc', '.5', '5.', null, 100] as $amount) {
            $this->assertFalse(Money::isValid($amount), var_export($amount, true));
        }
    }

    public function test_normalize_and_compare_without_floats(): void
    {
        $this->assertSame('100.00', Money::normalize('100'));
        $this->assertSame('0.50', Money::normalize('0.5'));
        $this->assertSame('7.00', Money::normalize('007'));
        $this->assertSame('9999999999.99', Money::normalize('9999999999.99'));
        $this->assertTrue(Money::isZero('0'));
        $this->assertTrue(Money::isZero('0.00'));
        $this->assertFalse(Money::isZero('0.01'));
        $this->assertTrue(Money::equals('10', '10.00'));

        $this->expectException(InvalidArgumentException::class);
        Money::normalize('-5');
    }

    public function test_display_format_uses_indian_grouping(): void
    {
        $this->assertSame('₹1,25,000.00', Money::format('125000', 'INR'));
        $this->assertSame('₹0.00', Money::format('0', 'INR'));
    }

    public function test_safe_label(): void
    {
        foreach (['Graduate', 'B.Ed.', '10+2 / Intermediate', 'Jammu & Kashmir', 'स्नातकोत्तर', 'क्‍ष (ZWJ)', "O'Brien"] as $ok) {
            $this->assertTrue(SafeLabel::passes($ok), $ok);
        }

        foreach (['=SUM(A1)', '+91', '-x', '@cmd', ' leading', "tab\tinside", "line\nbreak", '', 5] as $bad) {
            $this->assertFalse(SafeLabel::passes($bad), var_export($bad, true));
        }
    }
}
