<?php

namespace App\Domain\Auth;

use InvalidArgumentException;

/**
 * Time-based one-time passwords (RFC 6238, HMAC-SHA1, 30-second steps), as used by authenticator apps.
 */
final class Totp
{
    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    public static function generateSecret(int $bytes = 20): string
    {
        return self::base32Encode(random_bytes($bytes));
    }

    public static function code(string $base32Secret, int $unixTime, int $digits = 6, int $period = 30): string
    {
        $counter = intdiv($unixTime, $period);
        $hash = hash_hmac('sha1', pack('J', $counter), self::base32Decode($base32Secret), true);
        $offset = ord($hash[19]) & 0x0F;
        $binary = ((ord($hash[$offset]) & 0x7F) << 24) | (ord($hash[$offset + 1]) << 16)
            | (ord($hash[$offset + 2]) << 8) | ord($hash[$offset + 3]);

        return str_pad((string) ($binary % (10 ** $digits)), $digits, '0', STR_PAD_LEFT);
    }

    /** Accepts the current step and $window steps either side, to allow for clock drift. */
    public static function verify(string $base32Secret, string $code, int $unixTime, int $window = 1): bool
    {
        if (! preg_match('/^\d{6}$/', $code)) {
            return false;
        }
        for ($i = -$window; $i <= $window; $i++) {
            if (hash_equals(self::code($base32Secret, $unixTime + $i * 30), $code)) {
                return true;
            }
        }

        return false;
    }

    public static function uri(string $base32Secret, string $account, string $issuer = 'PharmaOS'): string
    {
        return sprintf('otpauth://totp/%s:%s?secret=%s&issuer=%s&period=30&digits=6',
            rawurlencode($issuer), rawurlencode($account), $base32Secret, rawurlencode($issuer));
    }

    public static function base32Encode(string $bytes): string
    {
        $bits = '';
        foreach (str_split($bytes) as $c) {
            $bits .= str_pad(decbin(ord($c)), 8, '0', STR_PAD_LEFT);
        }
        $out = '';
        foreach (str_split($bits, 5) as $chunk) {
            $out .= self::ALPHABET[bindec(str_pad($chunk, 5, '0'))];
        }

        return $out;
    }

    public static function base32Decode(string $text): string
    {
        $text = strtoupper(rtrim($text, '='));
        $bits = '';
        foreach (str_split($text) as $c) {
            $v = strpos(self::ALPHABET, $c);
            if ($v === false) {
                throw new InvalidArgumentException('Invalid base32 secret');
            }
            $bits .= str_pad(decbin($v), 5, '0', STR_PAD_LEFT);
        }
        $out = '';
        foreach (str_split($bits, 8) as $byte) {
            if (strlen($byte) === 8) {
                $out .= chr(bindec($byte));
            }
        }

        return $out;
    }
}
