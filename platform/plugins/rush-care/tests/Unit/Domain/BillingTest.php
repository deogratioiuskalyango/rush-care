<?php

namespace Botble\RushCare\Tests\Unit\Domain;

use Botble\RushCare\Domain\Billing;
use PHPUnit\Framework\TestCase;

class BillingTest extends TestCase
{
    public function test_state_moves_active_then_grace_then_read_only(): void
    {
        $this->assertSame('active', Billing::state('2027-03-31', '2027-03-31', 14));
        $this->assertSame('grace', Billing::state('2027-03-31', '2027-04-01', 14));
        $this->assertSame('grace', Billing::state('2027-03-31', '2027-04-14', 14));
        $this->assertSame('read_only', Billing::state('2027-03-31', '2027-04-15', 14));
        $this->assertSame('read_only', Billing::state('2027-03-31', '2027-04-01', 0));
    }

    public function test_extend_keeps_the_day_and_clamps_short_months(): void
    {
        $this->assertSame('2027-04-30', Billing::extend('2027-03-30', '2027-03-10', 1), 'paid early: adds on to the paid day');
        $this->assertSame('2027-02-28', Billing::extend('2027-01-31', '2027-01-20', 1));
        $this->assertSame('2028-02-29', Billing::extend('2028-01-31', '2028-01-20', 1));
        $this->assertSame('2027-07-31', Billing::extend('2027-01-31', '2027-01-20', 6));
        // Paid late: the new month runs from today, not from the old due date.
        $this->assertSame('2027-06-09', Billing::extend('2027-03-31', '2027-05-10', 1));
    }

    public function test_days_left(): void
    {
        $this->assertSame(3, Billing::daysLeft('2027-03-31', '2027-03-28'));
        $this->assertSame(-2, Billing::daysLeft('2027-03-31', '2027-04-02'));
    }
}
