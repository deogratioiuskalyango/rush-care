<?php

namespace Botble\RushCare\Tests\Unit\Domain;

use Botble\RushCare\Domain\DrugClassPolicy;
use Botble\RushCare\Domain\ExpiryBuckets;
use Botble\RushCare\Domain\PackUnits;
use Botble\RushCare\Domain\StockLedger;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class StockRulesTest extends TestCase
{
    public function test_pack_units(): void
    {
        $this->assertSame(20, PackUnits::toBase(2, 10));
        $this->assertSame(0, PackUnits::toBase(0, 100));
        $this->assertSame('2 strips (20 tablets)', PackUnits::label(2, 'strip', 10, 'tablet'));
        $this->assertSame('1 box', PackUnits::label(1, 'box', 1, 'sachet'));
        $this->assertSame('3 tablets', PackUnits::label(3, 'tablet', 1, 'tablet'));
    }

    public function test_unit_cost_rounds_to_nearest_shilling(): void
    {
        $this->assertSame(55, PackUnits::unitCost(550, 10));
        $this->assertSame(60, PackUnits::unitCost(5999, 100));
        $this->assertSame(1, PackUnits::unitCost(5, 10));   // 0.5 rounds up
        $this->assertSame(0, PackUnits::unitCost(4, 10));
        $this->assertSame(1700, PackUnits::unitCost(1700, 1));
    }

    public function test_pack_units_refuse_bad_input(): void
    {
        $this->expectException(InvalidArgumentException::class);
        PackUnits::toBase(2, 0);
    }

    public function test_ledger_sums_mixed_movements(): void
    {
        $onHand = StockLedger::onHand([
            ['batch_id' => 'a', 'qty_base_units' => 100],   // received a box
            ['batch_id' => 'a', 'qty_base_units' => -20],   // sold 2 strips
            ['batch_id' => 'a', 'qty_base_units' => -3],    // sold 3 tablets
            ['batch_id' => 'b', 'qty_base_units' => 0],
        ]);
        $this->assertSame(['a' => 77, 'b' => 0], $onHand);
        $this->assertTrue(StockLedger::oversells(0, 1));
        $this->assertFalse(StockLedger::oversells(5, 5));
    }

    public function test_expiry_buckets(): void
    {
        $today = '2027-03-12';
        $this->assertSame('expired', ExpiryBuckets::bucket('2027-03-12', $today));
        $this->assertSame('expired', ExpiryBuckets::bucket('2026-12-31', $today));
        $this->assertSame(30, ExpiryBuckets::bucket('2027-03-13', $today));
        $this->assertSame(60, ExpiryBuckets::bucket('2027-05-01', $today));
        $this->assertSame(90, ExpiryBuckets::bucket('2027-06-10', $today));
        $this->assertNull(ExpiryBuckets::bucket('2028-01-01', $today));
        $this->assertSame(-71, ExpiryBuckets::daysLeft('2026-12-31', $today));
    }

    public function test_drug_shop_cannot_stock_restricted_classes(): void
    {
        $this->assertTrue(DrugClassPolicy::canStock('drug_shop', 'C'));
        $this->assertFalse(DrugClassPolicy::canStock('drug_shop', 'B2'));
        $this->assertFalse(DrugClassPolicy::canStock('drug_shop', 'UNCLASSIFIED'));
        $this->assertTrue(DrugClassPolicy::canStock('retail_pharmacy', 'A'));
    }
}
