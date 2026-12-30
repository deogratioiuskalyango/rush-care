<?php

namespace Botble\RushCare\Domain;

use InvalidArgumentException;

/** Packs and strips to base units (tablet, capsule, ml). Whole numbers only. */
final class PackUnits
{
    public static function toBase(int $qty, int $baseUnitsPerPack): int
    {
        if ($qty < 0 || $baseUnitsPerPack < 1) {
            throw new InvalidArgumentException('Quantity must be 0 or more and a pack must hold at least 1 unit.');
        }

        return $qty * $baseUnitsPerPack;
    }

    /** "2 strips (20 tablets)"; base units shown alone when the pack is the base unit. */
    public static function label(int $qty, string $pack, int $baseUnitsPerPack, string $baseUnit): string
    {
        $packWord = $qty === 1 ? $pack : $pack.'s';
        if ($baseUnitsPerPack === 1) {
            return "{$qty} {$packWord}";
        }
        $base = self::toBase($qty, $baseUnitsPerPack);

        return "{$qty} {$packWord} ({$base} {$baseUnit}".($base === 1 ? '' : 's').')';
    }

    /** Cost per base unit from a pack cost, rounded to the nearest shilling (halves round up). */
    public static function unitCost(int $packCostUgx, int $baseUnitsPerPack): int
    {
        if ($packCostUgx < 0 || $baseUnitsPerPack < 1) {
            throw new InvalidArgumentException('Cost must be 0 or more and a pack must hold at least 1 unit.');
        }

        return intdiv($packCostUgx * 2 + $baseUnitsPerPack, $baseUnitsPerPack * 2);
    }

    /**
     * "strip=10, box=100" → ['strip' => 10, 'box' => 100]. Blank text is no packs.
     *
     * @return array<string, int>
     *
     * @throws InvalidArgumentException with a sentence for the user
     */
    public static function parseList(string $text): array
    {
        $packs = [];
        foreach (preg_split('/[,\n]+/', $text) ?: [] as $part) {
            if (trim($part) === '') {
                continue;
            }
            if (! preg_match('/^\s*([a-z][a-z ]{0,22}[a-z]|[a-z])\s*=\s*(\d{1,6})\s*$/i', $part, $m) || (int) $m[2] < 2) {
                throw new InvalidArgumentException('Write packs like "strip=10, box=100". Each pack holds 2 or more units. Check "'.trim($part).'".');
            }
            $name = strtolower(trim($m[1]));
            if ($name === 'unit' || isset($packs[$name])) {
                throw new InvalidArgumentException("Pack \"{$name}\" is listed twice or uses a reserved name.");
            }
            $packs[$name] = (int) $m[2];
        }

        return $packs;
    }

    /** @param  array<string, int>  $packs */
    public static function formatList(array $packs): string
    {
        return implode(', ', array_map(fn ($n, $u) => "{$n}={$u}", array_keys($packs), $packs));
    }
}
