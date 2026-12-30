<?php

namespace Botble\RushCare\Domain\Demand;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

/**
 * Turns one week of sold lines into PharmaOS demand observations
 * (contract: pharmaos/core/tests/fixtures/rushcare-bridge/observations.json on branch pharmaos-p1).
 *
 * Aggregates only: product code, name, quantity, average unit price. No customer, order or address data leaves the shop.
 * Pure: no facades, DB or HTTP.
 */
final class WeeklyDemand
{
    public const TZ = 'Africa/Kampala';

    /**
     * @param  iterable<array{code: string, name: string, qty: int, unit_price: int}>  $lines  sold lines in the week (unit_price in whole UGX)
     * @return list<array{id: string, external_code: string, external_name: string, period_start: string, period_end: string, qty_sold: int, uom: string, price_minor: int, currency: string}>
     */
    public static function observations(iterable $lines, string $weekStart): array
    {
        $start = self::monday($weekStart);
        $end = $start->modify('+6 days')->format('Y-m-d');

        $byCode = [];
        foreach ($lines as $line) {
            $code = trim($line['code']);
            if ($code === '' || $line['qty'] <= 0) {
                continue;
            }
            $byCode[$code] ??= ['name' => $line['name'], 'qty' => 0, 'value' => 0];
            $byCode[$code]['qty'] += $line['qty'];
            $byCode[$code]['value'] += $line['qty'] * $line['unit_price'];
        }
        ksort($byCode);

        $out = [];
        foreach ($byCode as $code => $agg) {
            $out[] = [
                'id' => self::observationId($start->format('Y-m-d'), (string) $code),
                'external_code' => (string) $code,
                'external_name' => mb_substr($agg['name'], 0, 255),
                'period_start' => $start->format('Y-m-d'),
                'period_end' => $end,
                'qty_sold' => $agg['qty'],
                'uom' => 'unit', // storefront sells whole packs; pack→base units come with the counter (Phase 1)
                'price_minor' => intdiv($agg['value'], $agg['qty']),
                'currency' => 'UGX',
            ];
        }

        return $out;
    }

    /**
     * UUID v7 that is the same every time for one (week, code): resending a week is then a harmless "duplicate"
     * at PharmaOS instead of a refused "duplicate_period". Timestamp = the week's Monday 00:00 Kampala; the rest from a hash.
     */
    public static function observationId(string $weekStart, string $code): string
    {
        $ms = self::monday($weekStart)->getTimestamp() * 1000;
        $hash = hash('sha256', "rushcare-demand|{$weekStart}|{$code}");
        $hex = str_pad(dechex($ms), 12, '0', STR_PAD_LEFT)
            .'7'.substr($hash, 0, 3)
            .dechex(8 | (hexdec($hash[3]) & 3)).substr($hash, 4, 3)
            .substr($hash, 7, 12);

        return substr($hex, 0, 8).'-'.substr($hex, 8, 4).'-'.substr($hex, 12, 4).'-'.substr($hex, 16, 4).'-'.substr($hex, 20, 12);
    }

    /** Monday (yyyy-mm-dd) of the last week that has fully ended in Kampala. */
    public static function lastCompleteWeek(DateTimeImmutable $now): string
    {
        $local = $now->setTimezone(new DateTimeZone(self::TZ));

        return $local->modify('monday this week')->modify('-7 days')->format('Y-m-d');
    }

    /** PharmaOS refuses periods that end in the future, so only weeks whose Sunday has passed in Kampala go out. */
    public static function hasEnded(string $weekStart, DateTimeImmutable $now): bool
    {
        return $weekStart <= self::lastCompleteWeek($now) && self::monday($weekStart) < $now;
    }

    private static function monday(string $date): DateTimeImmutable
    {
        $d = DateTimeImmutable::createFromFormat('!Y-m-d', $date, new DateTimeZone(self::TZ));
        if (! $d || $d->format('Y-m-d') !== $date || $d->format('N') !== '1') {
            throw new InvalidArgumentException("Week start must be a Monday as yyyy-mm-dd, got {$date}.");
        }

        return $d;
    }
}
