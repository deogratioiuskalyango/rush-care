<?php

namespace Botble\RushCare\Domain;

use DateTimeImmutable;

/**
 * Subscription state from the last paid day. Dates are Y-m-d in shop time.
 *
 * active: paid up. grace: past due but still fully working. read_only: past the grace period;
 * the shop can still sell and sync (never locked out mid-day) but can't change stock, products or staff.
 */
final class Billing
{
    public static function state(string $paidUntil, string $today, int $graceDays): string
    {
        if ($today <= $paidUntil) {
            return 'active';
        }

        return $today <= self::addDays($paidUntil, $graceDays) ? 'grace' : 'read_only';
    }

    /** New last-paid day after paying for $months. Late payers start from today, so the gap isn't charged twice or given free. */
    public static function extend(string $paidUntil, string $today, int $months): string
    {
        $from = new DateTimeImmutable(max($paidUntil, self::addDays($today, -1)));
        $day = (int) $from->format('j');
        $target = $from->modify('first day of this month')->modify("+{$months} months");
        // Keep the day of month, clamped to the target month's length (31 Jan + 1 month = 28/29 Feb).
        $last = (int) $target->format('t');

        return $target->setDate((int) $target->format('Y'), (int) $target->format('n'), min($day, $last))->format('Y-m-d');
    }

    public static function addDays(string $date, int $days): string
    {
        return (new DateTimeImmutable($date))->modify(($days >= 0 ? '+' : '').$days.' days')->format('Y-m-d');
    }

    public static function daysLeft(string $paidUntil, string $today): int
    {
        return (int) (new DateTimeImmutable($today))->diff(new DateTimeImmutable($paidUntil))->format('%r%a');
    }
}
