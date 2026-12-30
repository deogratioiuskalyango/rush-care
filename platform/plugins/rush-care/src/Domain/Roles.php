<?php

namespace Botble\RushCare\Domain;

/**
 * Who may do what inside a shop. One table so the counter, the owner pages and the tests agree.
 * Registered as `rc.<ability>` gates in the service provider.
 */
final class Roles
{
    public const OWNER = 'owner';

    public const PHARMACIST = 'pharmacist';

    public const ATTENDANT = 'attendant';

    public const ADMIN = 'admin';

    /** @var array<string, list<string>> */
    public const ABILITIES = [
        'sell' => [self::OWNER, self::PHARMACIST, self::ATTENDANT, self::ADMIN],
        'manage-stock' => [self::OWNER, self::PHARMACIST, self::ADMIN],
        'adjust-stock' => [self::OWNER, self::PHARMACIST, self::ADMIN],
        'void-sale' => [self::OWNER, self::PHARMACIST, self::ADMIN],
        'view-owner' => [self::OWNER, self::ADMIN],
        'manage-staff' => [self::OWNER, self::ADMIN],
        'view-audit' => [self::OWNER, self::ADMIN],
        'manage-billing' => [self::OWNER, self::ADMIN],
        'count-cash' => [self::OWNER, self::PHARMACIST, self::ATTENDANT, self::ADMIN],
        'take-repayment' => [self::OWNER, self::PHARMACIST, self::ATTENDANT, self::ADMIN],
        'manage-credit' => [self::OWNER, self::ADMIN], // consent and reminders
        // Health data (prescriptions, controlled register, records exports): never attendants.
        'view-prescriptions' => [self::OWNER, self::PHARMACIST, self::ADMIN],
        'export-records' => [self::OWNER, self::PHARMACIST, self::ADMIN],
        'manage-privacy' => [self::OWNER, self::ADMIN], // customer data export and erase
    ];

    public static function allows(?string $role, string $ability): bool
    {
        return $role !== null && in_array($role, self::ABILITIES[$ability] ?? [], true);
    }
}
