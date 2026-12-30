<?php

namespace Botble\RushCare\Tests\Unit\Domain\Demand;

use Botble\RushCare\Domain\Demand\WeeklyDemand;
use DateTimeImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class WeeklyDemandTest extends TestCase
{
    private const UUID7 = '/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/';

    private function lines(): array
    {
        return [
            ['code' => 'RC-0002', 'name' => 'Test product B', 'qty' => 1, 'unit_price' => 12000],
            ['code' => 'RC-0001', 'name' => 'Test product A', 'qty' => 2, 'unit_price' => 5000],
            ['code' => 'RC-0001', 'name' => 'Test product A', 'qty' => 1, 'unit_price' => 6000],
            ['code' => '', 'name' => 'No code', 'qty' => 4, 'unit_price' => 100],
            ['code' => 'RC-0003', 'name' => 'Returned only', 'qty' => 0, 'unit_price' => 100],
        ];
    }

    public function test_sums_quantity_per_product_and_averages_price_in_whole_ugx(): void
    {
        $obs = WeeklyDemand::observations($this->lines(), '2026-12-07');

        $this->assertSame(['RC-0001', 'RC-0002'], array_column($obs, 'external_code'));
        $this->assertSame(3, $obs[0]['qty_sold']);
        $this->assertSame(5333, $obs[0]['price_minor']); // (2×5000 + 6000) / 3, integer
        $this->assertSame(['2026-12-07', '2026-12-13'], [$obs[0]['period_start'], $obs[0]['period_end']]);
    }

    public function test_every_row_meets_the_pharmaos_contract(): void
    {
        $fixture = json_decode(file_get_contents(__DIR__.'/../../../fixtures/pharmaos-bridge/observations.json'), true);
        $allowed = array_unique(array_merge(...array_map('array_keys', $fixture['observations'])));

        foreach (WeeklyDemand::observations($this->lines(), '2026-12-07') as $o) {
            $this->assertSame([], array_diff(array_keys($o), $allowed), 'only fields the contract knows');
            $this->assertMatchesRegularExpression(self::UUID7, $o['id']);
            $this->assertIsInt($o['qty_sold']);
            $this->assertIsInt($o['price_minor']);
            $this->assertSame('UGX', $o['currency']);
            $this->assertArrayNotHasKey('customer', $o);
        }
    }

    public function test_ids_are_stable_for_the_same_week_and_product(): void
    {
        $a = WeeklyDemand::observationId('2026-12-07', 'RC-0001');

        $this->assertSame($a, WeeklyDemand::observationId('2026-12-07', 'RC-0001'));
        $this->assertNotSame($a, WeeklyDemand::observationId('2026-12-14', 'RC-0001'));
        $this->assertNotSame($a, WeeklyDemand::observationId('2026-12-07', 'RC-0002'));
        // Timestamp part is Monday 00:00 Kampala = Sunday 21:00 UTC.
        $ms = hexdec(str_replace('-', '', substr($a, 0, 13)));
        $this->assertSame('2026-12-06 21:00', gmdate('Y-m-d H:i', intdiv($ms, 1000)));
    }

    public function test_last_complete_week_uses_kampala_time(): void
    {
        // Sunday 22:30 UTC is already Monday 01:30 in Kampala: the week of 7 Dec has just ended.
        $this->assertSame('2026-12-07', WeeklyDemand::lastCompleteWeek(new DateTimeImmutable('2026-12-13T22:30:00Z')));
        $this->assertSame('2026-11-30', WeeklyDemand::lastCompleteWeek(new DateTimeImmutable('2026-12-13T20:00:00Z')));
    }

    public function test_only_finished_weeks_may_be_sent(): void
    {
        $now = new DateTimeImmutable('2026-12-15T10:00:00Z');

        $this->assertTrue(WeeklyDemand::hasEnded('2026-12-07', $now));
        $this->assertFalse(WeeklyDemand::hasEnded('2026-12-14', $now));
    }

    public function test_rejects_a_start_that_is_not_a_monday(): void
    {
        $this->expectException(InvalidArgumentException::class);
        WeeklyDemand::observations([], '2026-12-08');
    }
}
