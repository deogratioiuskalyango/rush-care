<?php

namespace App\Domain\Demand;

use DateTimeImmutable;

/**
 * Checks on one sell-through observation from an outlet. Problems are returned, not thrown, so one
 * bad row is reported back to the sender without blocking the rest of the batch.
 */
final class ObservationRules
{
    public const MAX_PERIOD_DAYS = 31;

    /**
     * @param  array<string, mixed>  $o
     * @return list<string> plain-language problems; empty when the row is fine
     */
    public static function problems(array $o, DateTimeImmutable $today): array
    {
        $p = [];
        foreach (['id', 'external_code', 'period_start', 'period_end', 'qty_sold', 'uom'] as $field) {
            if (! isset($o[$field]) || $o[$field] === '') {
                $p[] = "{$field} is missing";
            }
        }
        if ($p !== []) {
            return $p;
        }
        if (! preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i', (string) $o['id'])) {
            $p[] = 'id must be a UUID v7 made on the sending device';
        }
        $start = self::date($o['period_start']);
        $end = self::date($o['period_end']);
        if (! $start || ! $end) {
            $p[] = 'period dates must be YYYY-MM-DD';
        } else {
            $days = (int) $start->diff($end)->format('%r%a') + 1;
            if ($days < 1) {
                $p[] = 'period_end is before period_start';
            } elseif ($days > self::MAX_PERIOD_DAYS) {
                $p[] = 'period is longer than '.self::MAX_PERIOD_DAYS.' days; send weekly or monthly rows';
            }
            if ($end > $today) {
                $p[] = 'period ends in the future';
            }
            if (isset($o['stockout_days']) && $days >= 1 && (! is_int($o['stockout_days']) || $o['stockout_days'] < 0 || $o['stockout_days'] > $days)) {
                $p[] = 'stockout_days must be between 0 and the number of days in the period';
            }
        }
        foreach (['qty_sold', 'qty_on_hand', 'price_minor'] as $int) {
            if (isset($o[$int]) && (! is_int($o[$int]) || $o[$int] < 0)) {
                $p[] = "{$int} must be a whole number, zero or more";
            }
        }
        if (isset($o['price_minor']) && ! preg_match('/^[A-Z]{3}$/', (string) ($o['currency'] ?? ''))) {
            $p[] = 'currency (e.g. UGX) is needed with a price';
        }

        return $p;
    }

    private static function date(mixed $v): ?DateTimeImmutable
    {
        $d = is_string($v) ? DateTimeImmutable::createFromFormat('!Y-m-d', $v) : false;

        return $d && $d->format('Y-m-d') === $v ? $d : null;
    }
}
