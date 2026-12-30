<?php

namespace Botble\RushCare\Tests\Unit\Domain;

use Botble\RushCare\Domain\Money;
use PHPUnit\Framework\TestCase;

class MoneyTest extends TestCase
{
    public function test_format(): void
    {
        $this->assertSame('UGX 0', Money::format(0));
        $this->assertSame('UGX 12,500', Money::format(12500));
        $this->assertSame('UGX 9,999,999', Money::format(9999999));
        $this->assertSame('-UGX 7,000', Money::format(-7000));
    }

    public function test_arithmetic_stays_integer(): void
    {
        $total = Money::ugx(1000)->times(3)->plus(Money::ugx(500))->minus(Money::ugx(200));
        $this->assertSame(3300, $total->ugx);
        $this->assertSame('UGX 3,300', (string) $total);
    }

    public function test_overflow_is_refused(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Money::ugx(PHP_INT_MAX)->times(2);
    }
}
