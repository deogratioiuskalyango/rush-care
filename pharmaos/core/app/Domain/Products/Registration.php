<?php

namespace App\Domain\Products;

use DateTimeImmutable;

/** Marketing authorisation status. A product may be sold in a country only with a granted, unexpired registration. */
final class Registration
{
    public const STATUSES = ['planned', 'submitted', 'queried', 'granted', 'expired', 'withdrawn'];

    /** Regulators known to the system. Jurisdiction is data; add one here and in a migration. */
    public const AUTHORITIES = ['NDA' => 'UG', 'NDHPA' => 'UG', 'PPB' => 'KE', 'TMDA' => 'TZ', 'RFDA' => 'RW', 'DFCA' => 'SS'];

    public static function isSellable(string $status, ?DateTimeImmutable $expiresOn, DateTimeImmutable $today): bool
    {
        return $status === 'granted' && ($expiresOn === null || $expiresOn->format('Y-m-d') >= $today->format('Y-m-d'));
    }

    public static function authorityMatchesCountry(string $authority, string $country): bool
    {
        return (self::AUTHORITIES[$authority] ?? null) === strtoupper($country);
    }
}
