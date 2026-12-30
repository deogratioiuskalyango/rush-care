<?php

namespace Botble\RushCare\Domain;

/** What a customer owes, and whether the shop may text them a reminder. */
final class CreditBook
{
    /**
     * @param  list<int>  $credited  credit payment amounts on the customer's live sales
     * @param  list<int>  $repaid  repayments received
     */
    public static function balance(array $credited, array $repaid): int
    {
        return array_sum($credited) - array_sum($repaid);
    }

    /**
     * null when a reminder may go; otherwise why not. Consent is required by the Data Protection
     * and Privacy Act 2019: no recorded consent, no message, whatever the owner asks.
     */
    public static function reminderBlock(?string $consentAt, ?string $phone, int $balance): ?string
    {
        return match (true) {
            $consentAt === null => 'no_consent',
            $phone === null || ! preg_match('/^\+?[0-9]{9,15}$/', $phone) => 'no_phone',
            $balance <= 0 => 'nothing_owed',
            default => null,
        };
    }

    /** Uganda numbers to +256 form: 0772123456 → +256772123456. Other shapes are returned as given. */
    public static function phone(string $raw): string
    {
        $digits = preg_replace('/[^0-9+]/', '', $raw) ?? '';

        return preg_match('/^0[0-9]{9}$/', $digits) ? '+256'.substr($digits, 1) : $digits;
    }

    /** One SMS segment. Names are shortened first so the amount and the opt-out are never cut. */
    public static function reminderText(string $shop, string $customer, int $balance): string
    {
        $first = explode(' ', trim($customer))[0];

        return mb_substr(mb_substr($shop, 0, 30).': Hello '.mb_substr($first, 0, 20).', your balance is '.Money::format($balance).'. Please pay when you next visit. Reply STOP to stop.', 0, 160);
    }
}
