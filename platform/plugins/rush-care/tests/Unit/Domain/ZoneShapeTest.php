<?php

namespace Botble\RushCare\Tests\Unit\Domain;

use Botble\RushCare\Domain\ZoneShape;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ZoneShapeTest extends TestCase
{
    private const SQUARE = [[32.58, 0.34], [32.6, 0.34], [32.6, 0.36], [32.58, 0.36], [32.58, 0.34]];

    public function test_empty_means_no_shape(): void
    {
        $this->assertNull(ZoneShape::normalize(null));
        $this->assertNull(ZoneShape::normalize(''));
    }

    public function test_polygon_from_json_is_rounded_and_closed(): void
    {
        $open = [[32.5812345678, 0.3412345678], [32.6, 0.34], [32.6, 0.36]];
        $shape = ZoneShape::normalize(json_encode(['type' => 'Polygon', 'coordinates' => [$open]]));

        $this->assertSame('Polygon', $shape['type']);
        $ring = $shape['coordinates'][0];
        $this->assertCount(4, $ring);
        $this->assertSame([32.581235, 0.341235], $ring[0]);
        $this->assertSame($ring[0], $ring[3]);
    }

    public function test_multipolygon_with_one_part_becomes_polygon(): void
    {
        $this->assertSame('Polygon', ZoneShape::normalize(['type' => 'MultiPolygon', 'coordinates' => [[self::SQUARE]]])['type']);
        $this->assertSame('MultiPolygon', ZoneShape::normalize(['type' => 'MultiPolygon', 'coordinates' => [[self::SQUARE], [self::SQUARE]]])['type']);
    }

    /** @return array<string, array{0: mixed}> */
    public static function badShapes(): array
    {
        return [
            'not json' => ['{oops'],
            'point' => [['type' => 'Point', 'coordinates' => [32.5, 0.3]]],
            'two corners' => [['type' => 'Polygon', 'coordinates' => [[[32.5, 0.3], [32.6, 0.3]]]]],
            'off the map' => [['type' => 'Polygon', 'coordinates' => [[[32.5, 0.3], [200, 0.3], [32.6, 0.4]]]]],
            'text coordinate' => [['type' => 'Polygon', 'coordinates' => [[['x', 0.3], [32.6, 0.3], [32.6, 0.4]]]]],
            'too many corners' => [['type' => 'Polygon', 'coordinates' => [array_map(fn ($i) => [32 + $i / 10000, 0.3 + ($i % 2) / 100], range(0, ZoneShape::MAX_POINTS + 1))]]],
        ];
    }

    #[DataProvider('badShapes')]
    public function test_rejects_bad_shapes(mixed $shape): void
    {
        $this->expectException(InvalidArgumentException::class);
        ZoneShape::normalize($shape);
    }
}
