<?php

namespace Botble\RushCare\Domain;

use InvalidArgumentException;

/**
 * The area a delivery zone covers, as a GeoJSON Polygon or MultiPolygon drawn on the admin map.
 * Everything from the browser passes through normalize() before it is stored.
 */
final class ZoneShape
{
    public const MAX_POINTS = 2000;

    public const COLORS = ['#0F766E', '#2563EB', '#C2410C', '#7C3AED', '#BE123C', '#4D7C0F', '#A16207', '#0E7490'];

    /**
     * @return array{type: string, coordinates: list<mixed>}|null null when there is no shape
     */
    public static function normalize(mixed $geometry): ?array
    {
        if ($geometry === null || $geometry === '' || $geometry === []) {
            return null;
        }
        if (is_string($geometry)) {
            $geometry = json_decode($geometry, true);
        }
        if (! is_array($geometry) || ! isset($geometry['type'], $geometry['coordinates']) || ! is_array($geometry['coordinates'])) {
            throw new InvalidArgumentException('The map shape could not be read. Draw the area again.');
        }

        $polygons = match ($geometry['type']) {
            'Polygon' => [$geometry['coordinates']],
            'MultiPolygon' => $geometry['coordinates'],
            default => throw new InvalidArgumentException('Draw the zone as an area, not a line or a point.'),
        };

        $points = 0;
        $clean = [];
        foreach ($polygons as $rings) {
            if (! is_array($rings) || $rings === []) {
                throw new InvalidArgumentException('The map shape has an empty area. Draw it again.');
            }
            $cleanRings = [];
            foreach ($rings as $ring) {
                $ring = self::ring($ring);
                $points += count($ring);
                $cleanRings[] = $ring;
            }
            $clean[] = $cleanRings;
        }
        if ($points > self::MAX_POINTS) {
            throw new InvalidArgumentException('The shape has too many corners. Draw a simpler outline.');
        }

        return count($clean) === 1
            ? ['type' => 'Polygon', 'coordinates' => $clean[0]]
            : ['type' => 'MultiPolygon', 'coordinates' => $clean];
    }

    /**
     * Is the pin inside the shape? Points inside a hole of a polygon are outside. A point exactly on an
     * edge may fall either way; at 6 decimals that is a 10 cm strip, so it does not matter for delivery.
     *
     * @param  array{type?: string, coordinates?: list<mixed>}|null  $geometry  a shape from normalize()
     */
    public static function contains(?array $geometry, float $lat, float $lng): bool
    {
        $polygons = match ($geometry['type'] ?? null) {
            'Polygon' => [$geometry['coordinates'] ?? []],
            'MultiPolygon' => $geometry['coordinates'] ?? [],
            default => [],
        };
        foreach ($polygons as $rings) {
            if (! is_array($rings) || $rings === [] || ! self::inRing($rings[0], $lat, $lng)) {
                continue;
            }
            $inHole = false;
            foreach (array_slice($rings, 1) as $hole) {
                $inHole = $inHole || self::inRing($hole, $lat, $lng);
            }
            if (! $inHole) {
                return true;
            }
        }

        return false;
    }

    /**
     * A pin from the browser: two numbers on the map, or null.
     *
     * @return array{lat: float, lng: float}|null
     */
    public static function pin(mixed $lat, mixed $lng): ?array
    {
        if (! is_numeric($lat) || ! is_numeric($lng)) {
            return null;
        }
        [$lat, $lng] = [round((float) $lat, 6), round((float) $lng, 6)];

        return is_finite($lat) && is_finite($lng) && abs($lat) <= 90 && abs($lng) <= 180 ? ['lat' => $lat, 'lng' => $lng] : null;
    }

    /** Ray casting over a ring of [lng, lat]. */
    private static function inRing(mixed $ring, float $lat, float $lng): bool
    {
        if (! is_array($ring)) {
            return false;
        }
        $inside = false;
        $n = count($ring);
        for ($i = 0, $j = $n - 1; $i < $n; $j = $i++) {
            [$xi, $yi] = [(float) $ring[$i][0], (float) $ring[$i][1]];
            [$xj, $yj] = [(float) $ring[$j][0], (float) $ring[$j][1]];
            if (($yi > $lat) !== ($yj > $lat) && $lng < ($xj - $xi) * ($lat - $yi) / ($yj - $yi) + $xi) {
                $inside = ! $inside;
            }
        }

        return $inside;
    }

    /** @return list<array{0: float, 1: float}> a closed ring of [lng, lat], 6 decimals (about 10 cm) */
    private static function ring(mixed $ring): array
    {
        if (! is_array($ring)) {
            throw new InvalidArgumentException('The map shape could not be read. Draw the area again.');
        }
        $out = [];
        foreach ($ring as $p) {
            if (! is_array($p) || count($p) < 2 || ! is_numeric($p[0] ?? null) || ! is_numeric($p[1] ?? null)) {
                throw new InvalidArgumentException('The map shape could not be read. Draw the area again.');
            }
            [$lng, $lat] = [round((float) $p[0], 6), round((float) $p[1], 6)];
            if (! is_finite($lng) || ! is_finite($lat) || abs($lng) > 180 || abs($lat) > 90) {
                throw new InvalidArgumentException('Part of the shape is off the map. Draw the area again.');
            }
            $out[] = [$lng, $lat];
        }
        if ($out !== [] && $out[0] !== $out[count($out) - 1]) {
            $out[] = $out[0];
        }
        if (count($out) < 4) {
            throw new InvalidArgumentException('An area needs at least 3 corners.');
        }

        return $out;
    }
}
