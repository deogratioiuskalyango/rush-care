<?php

namespace App\Domain\Support;

/**
 * Deterministic JSON for hashing: keys sorted at every level, no whitespace, and every scalar except
 * int/bool/null written as a string so a round trip through PostgreSQL jsonb gives the same bytes.
 */
final class CanonicalJson
{
    public static function encode(mixed $value): string
    {
        return json_encode(self::normalise($value), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    private static function normalise(mixed $v): mixed
    {
        if (is_array($v)) {
            if (! array_is_list($v)) {
                ksort($v, SORT_STRING);
            }

            return array_map(self::normalise(...), $v);
        }
        if ($v === null || is_bool($v) || is_int($v)) {
            return $v;
        }
        if ($v instanceof \DateTimeInterface) {
            return \DateTimeImmutable::createFromInterface($v)->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.u\Z');
        }

        return (string) $v;
    }
}
