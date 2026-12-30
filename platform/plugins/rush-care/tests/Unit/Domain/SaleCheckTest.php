<?php

namespace Botble\RushCare\Tests\Unit\Domain;

use Botble\RushCare\Domain\BusinessDate;
use Botble\RushCare\Domain\SaleCheck;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

class SaleCheckTest extends TestCase
{
    /** @return array{outlet_type: string, drug_class: string, expiry_date: string, blocked_reason: ?string, today: string} */
    private function rule(string $expiry = '2028-01-01', ?string $blocked = null, string $class = 'C'): array
    {
        return ['outlet_type' => 'drug_shop', 'drug_class' => $class, 'expiry_date' => $expiry, 'blocked_reason' => $blocked, 'today' => '2027-03-12'];
    }

    public function test_clean_cash_sale_with_change(): void
    {
        $r = SaleCheck::evaluate(
            [['qty_base_units' => 20, 'unit_price_ugx' => 100, 'on_hand' => 50, 'rule' => $this->rule()],
                ['qty_base_units' => 1, 'unit_price_ugx' => 12500, 'on_hand' => 1, 'rule' => $this->rule()]],
            [['method' => 'cash', 'amount_ugx' => 14500, 'tendered_ugx' => 20000]],
        );
        $this->assertSame(14500, $r['total_ugx']);
        $this->assertSame([2000, 12500], $r['line_totals']);
        $this->assertSame([['change_ugx' => 5500]], $r['payments']);
        $this->assertSame([], $r['flags']);
    }

    public function test_flags_never_reject(): void
    {
        $r = SaleCheck::evaluate(
            [['qty_base_units' => 5, 'unit_price_ugx' => 100, 'on_hand' => 2, 'rule' => $this->rule('2027-03-12')],
                ['qty_base_units' => 1, 'unit_price_ugx' => 100, 'on_hand' => 9, 'rule' => $this->rule(blocked: 'recalled')]],
            [['method' => 'mtn_momo', 'amount_ugx' => 500, 'tendered_ugx' => null]],
        );
        $this->assertSame(600, $r['total_ugx']);
        $this->assertSame([['rule_violation:expired', 'oversold'], ['rule_violation:recalled']], $r['line_flags']);
        $this->assertSame(['rule_violation:expired', 'oversold', 'rule_violation:recalled', 'payment_mismatch'], $r['flags']);
    }

    public function test_seven_digit_total_and_mixed_payment(): void
    {
        $r = SaleCheck::evaluate(
            [['qty_base_units' => 3, 'unit_price_ugx' => 3333333, 'on_hand' => 3, 'rule' => $this->rule()]],
            [['method' => 'cash', 'amount_ugx' => 4999999, 'tendered_ugx' => 5000000], ['method' => 'airtel_money', 'amount_ugx' => 5000000, 'tendered_ugx' => null]],
        );
        $this->assertSame(9999999, $r['total_ugx']);
        $this->assertSame([['change_ugx' => 1], ['change_ugx' => 0]], $r['payments']);
        $this->assertSame([], $r['flags']);
    }

    public function test_box_price_below_list_is_kept_and_above_list_is_capped(): void
    {
        // Box of 100 at UGX 9,000 against 100 × UGX 100: the phone's lower total stands.
        $r = SaleCheck::evaluate(
            [['qty_base_units' => 100, 'unit_price_ugx' => 100, 'line_total_ugx' => 9000, 'on_hand' => 100, 'rule' => $this->rule()],
                ['qty_base_units' => 2, 'unit_price_ugx' => 500, 'line_total_ugx' => 5000, 'on_hand' => 9, 'rule' => $this->rule()]],
            [['method' => 'cash', 'amount_ugx' => 10000, 'tendered_ugx' => 10000]],
        );
        $this->assertSame([9000, 1000], $r['line_totals']);
        $this->assertSame(10000, $r['total_ugx']);
        $this->assertSame(['price_above_list'], $r['flags']);
    }

    public function test_discount_comes_off_and_cannot_go_below_zero(): void
    {
        $lines = [['qty_base_units' => 10, 'unit_price_ugx' => 100, 'on_hand' => 50, 'rule' => $this->rule()]];
        $r = SaleCheck::evaluate($lines, [['method' => 'cash', 'amount_ugx' => 900, 'tendered_ugx' => 1000]], 100);
        $this->assertSame([900, 100, []], [$r['total_ugx'], $r['discount_ugx'], $r['flags']]);

        $r = SaleCheck::evaluate($lines, [['method' => 'cash', 'amount_ugx' => 0, 'tendered_ugx' => 0]], 5000);
        $this->assertSame([0, 1000, ['discount_too_big']], [$r['total_ugx'], $r['discount_ugx'], $r['flags']]);
    }

    public function test_business_date_crosses_midnight_in_kampala(): void
    {
        $this->assertSame('2027-03-12', BusinessDate::of(new DateTimeImmutable('2027-03-12T20:59:59Z')));
        $this->assertSame('2027-03-13', BusinessDate::of(new DateTimeImmutable('2027-03-12T21:00:00Z')));
    }
}
