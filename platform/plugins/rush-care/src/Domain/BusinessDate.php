<?php

namespace Botble\RushCare\Domain;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;

/** The shop's trading day for an instant. Kampala is UTC+3 all year. */
final class BusinessDate
{
    public static function of(DateTimeInterface $instant, string $timezone = 'Africa/Kampala'): string
    {
        return DateTimeImmutable::createFromInterface($instant)->setTimezone(new DateTimeZone($timezone))->format('Y-m-d');
    }
}
