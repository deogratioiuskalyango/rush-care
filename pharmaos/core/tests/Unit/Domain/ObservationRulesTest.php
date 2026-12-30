<?php

namespace Tests\Unit\Domain;

use App\Domain\Demand\ObservationRules;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

class ObservationRulesTest extends TestCase
{
    private function row(array $over = []): array
    {
        return array_merge(['id' => '019b1d2e-7c4a-7d3e-9f10-2a3b4c5d6e7f', 'external_code' => 'SKU-1', 'period_start' => '2026-12-01',
            'period_end' => '2026-12-07', 'qty_sold' => 420, 'qty_on_hand' => 60, 'stockout_days' => 1, 'uom' => 'capsule'], $over);
    }

    private function problems(array $over = []): array
    {
        return ObservationRules::problems($this->row($over), new DateTimeImmutable('2026-12-14'));
    }

    public function test_good_weekly_row_passes(): void
    {
        $this->assertSame([], $this->problems());
    }

    public function test_missing_fields(): void
    {
        $this->assertSame(['qty_sold is missing'], ObservationRules::problems(array_diff_key($this->row(), ['qty_sold' => 1]), new DateTimeImmutable('2026-12-14')));
    }

    public function test_id_must_be_uuid_v7(): void
    {
        $this->assertContains('id must be a UUID v7 made on the sending device', $this->problems(['id' => '6ba7b810-9dad-11d1-80b4-00c04fd430c8']));
    }

    public function test_period_rules(): void
    {
        $this->assertContains('period_end is before period_start', $this->problems(['period_end' => '2026-11-30']));
        $this->assertContains('period ends in the future', $this->problems(['period_start' => '2026-12-14', 'period_end' => '2026-12-20']));
        $this->assertNotEmpty($this->problems(['period_start' => '2026-10-01', 'period_end' => '2026-12-01']));
        $this->assertContains('period dates must be YYYY-MM-DD', $this->problems(['period_start' => '2026-02-30']));
    }

    public function test_quantities_are_whole_non_negative_numbers(): void
    {
        $this->assertNotEmpty($this->problems(['qty_sold' => -1]));
        $this->assertNotEmpty($this->problems(['qty_sold' => 2.5]));
        $this->assertNotEmpty($this->problems(['qty_sold' => '10']));
        $this->assertSame([], $this->problems(['qty_sold' => 0]));
    }

    public function test_stockout_days_fit_the_period(): void
    {
        $this->assertNotEmpty($this->problems(['stockout_days' => 8]));
        $this->assertSame([], $this->problems(['stockout_days' => 7]));
    }

    public function test_price_needs_currency(): void
    {
        $this->assertNotEmpty($this->problems(['price_minor' => 1500]));
        $this->assertSame([], $this->problems(['price_minor' => 1500, 'currency' => 'UGX']));
    }
}
