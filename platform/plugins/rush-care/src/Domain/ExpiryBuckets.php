<?php

namespace Botble\RushCare\Domain;

use DateTimeImmutable;

/** Expired, or within 30/60/90 days (per-shop warn days). */
final class ExpiryBuckets
{
    public static function daysLeft(string $expiryDate, string $today): int
    {
        $diff = (new DateTimeImmutable($today))->diff(new DateTimeImmutable($expiryDate));

        return (int) $diff->days * ($diff->invert ? -1 : 1);
    }

    /**
     * @param  list<int>  $warnDays  e.g. [30, 60, 90]
     * @return 'expired'|int|null the smallest warn window it falls in, or null when further out
     */
    public static function bucket(string $expiryDate, string $today, array $warnDays = [30, 60, 90]): string|int|null
    {
        $days = self::daysLeft($expiryDate, $today);
        if ($days <= 0) {
            return 'expired';
        }
        sort($warnDays);
        foreach ($warnDays as $window) {
            if ($days <= $window) {
                return $window;
            }
        }

        return null;
    }
}
