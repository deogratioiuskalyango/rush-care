<?php

namespace Botble\RushCare\Domain;

/**
 * Delivery status rules (pure PHP, no I/O).
 * pending → packed → out_for_delivery → delivered | failed; failed → packed (retry); any open state → cancelled.
 */
final class DeliveryFlow
{
    public const STATUSES = ['pending', 'packed', 'out_for_delivery', 'delivered', 'failed', 'cancelled'];

    private const NEXT = [
        'pending' => ['packed', 'cancelled'],
        'packed' => ['out_for_delivery', 'cancelled'],
        'out_for_delivery' => ['delivered', 'failed'],
        'failed' => ['packed', 'cancelled'],
        'delivered' => [],
        'cancelled' => [],
    ];

    public const MAX_OTP_TRIES = 5;

    public static function canMove(string $from, string $to): bool
    {
        return in_array($to, self::NEXT[$from] ?? [], true);
    }

    /** 4-digit code the customer reads out to the rider. */
    public static function newOtp(): string
    {
        return str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT);
    }

    /** @return array{ok: bool, locked: bool} */
    public static function checkOtp(string $hash, string $entered, int $triesSoFar): array
    {
        if ($triesSoFar >= self::MAX_OTP_TRIES) {
            return ['ok' => false, 'locked' => true];
        }
        $ok = password_verify(trim($entered), $hash);

        return ['ok' => $ok, 'locked' => ! $ok && $triesSoFar + 1 >= self::MAX_OTP_TRIES];
    }

    /**
     * Pick a zone. With a map pin, the first zone whose drawn area holds the pin wins. Without a pin, or
     * when no drawn area holds it, match the zone keywords against the address (case-insensitive).
     *
     * @param  array<int, array{id: mixed, keywords: string[], area?: array<string, mixed>|null}>  $zones
     * @param  array{lat: float, lng: float}|null  $pin
     */
    public static function matchZone(string $address, array $zones, ?array $pin = null): mixed
    {
        if ($pin !== null) {
            foreach ($zones as $zone) {
                if (ZoneShape::contains($zone['area'] ?? null, $pin['lat'], $pin['lng'])) {
                    return $zone['id'];
                }
            }
        }
        $haystack = mb_strtolower($address);
        foreach ($zones as $zone) {
            foreach ($zone['keywords'] as $word) {
                if ($word !== '' && str_contains($haystack, mb_strtolower(trim($word)))) {
                    return $zone['id'];
                }
            }
        }

        return null;
    }

    /**
     * Keep-cold items go only to an address whose zone (the same first match as matchZone) is marked
     * cold-chain OK. No matching zone means no.
     *
     * @param  list<array{id: mixed, keywords: list<string>, cold_chain_ok: bool, area?: array<string, mixed>|null}>  $zones  active zones, in order
     * @param  array{lat: float, lng: float}|null  $pin
     */
    public static function coldDeliveryAllowed(string $address, array $zones, ?array $pin = null): bool
    {
        $id = self::matchZone($address, $zones, $pin);
        foreach ($zones as $zone) {
            if ($id !== null && $zone['id'] === $id) {
                return $zone['cold_chain_ok'];
            }
        }

        return false;
    }
}
