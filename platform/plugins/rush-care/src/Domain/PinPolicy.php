<?php

namespace Botble\RushCare\Domain;

/**
 * Staff PINs on a counter phone. Mirrored in resources/counter/pin.js; both run
 * tests/fixtures/rules/pin.json. Times are milliseconds so PHP and JS agree.
 */
final class PinPolicy
{
    public const MAX_TRIES = 5;

    public const LOCK_MS = 300_000;          // 5 minutes

    public const ITERATIONS = 100_000;       // PBKDF2-SHA256; tune on the pilot phone (< 300 ms)

    /** 4–6 digits, not one repeated digit, not a straight run up or down (1234, 9876). */
    public static function weakReason(string $pin): ?string
    {
        if (! preg_match('/^\d{4,6}$/', $pin)) {
            return 'format';
        }
        $digits = array_map('intval', str_split($pin));
        $steps = array_unique(array_map(fn ($a, $b) => $b - $a, array_slice($digits, 0, -1), array_slice($digits, 1)));
        if (count($steps) === 1 && in_array(reset($steps), [-1, 0, 1], true)) {
            return 'too_simple';
        }

        return null;
    }

    /**
     * @param  array{failures: int, locked_until: ?int}  $state
     * @return array{failures: int, locked_until: ?int}
     */
    public static function after(array $state, bool $ok, int $nowMs): array
    {
        if ($ok) {
            return ['failures' => 0, 'locked_until' => null];
        }
        $failures = $state['failures'] + 1;

        return $failures >= self::MAX_TRIES
            ? ['failures' => 0, 'locked_until' => $nowMs + self::LOCK_MS]
            : ['failures' => $failures, 'locked_until' => $state['locked_until']];
    }

    /** @param  array{failures: int, locked_until: ?int}  $state */
    public static function lockedFor(array $state, int $nowMs): int
    {
        return max(0, ($state['locked_until'] ?? 0) - $nowMs);
    }

    /** Hex PBKDF2-SHA256 (32 bytes) of the PIN with a hex salt. Same output as WebCrypto deriveBits(256). */
    public static function hash(string $pin, string $saltHex, int $iterations): string
    {
        return bin2hex(hash_pbkdf2('sha256', $pin, (string) hex2bin($saltHex), $iterations, 32, true));
    }
}
