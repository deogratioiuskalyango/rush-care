<?php

namespace Botble\RushCare\Tests\Unit\Domain;

use Botble\RushCare\Domain\PackUnits;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PackListTest extends TestCase
{
    public function test_parses_and_formats_packs(): void
    {
        $this->assertSame(['strip' => 10, 'box' => 100], PackUnits::parseList(' Strip = 10, box=100 '));
        $this->assertSame([], PackUnits::parseList(''));
        $this->assertSame('strip=10, box=100', PackUnits::formatList(['strip' => 10, 'box' => 100]));
    }

    /** @return array<string, array{string}> */
    public static function bad(): array
    {
        return ['no number' => ['strip'], 'one unit' => ['strip=1'], 'decimal' => ['strip=2.5'], 'twice' => ['box=10, box=20'], 'reserved' => ['unit=5'], 'negative' => ['box=-3']];
    }

    #[DataProvider('bad')]
    public function test_refuses_bad_lists(string $text): void
    {
        $this->expectException(InvalidArgumentException::class);
        PackUnits::parseList($text);
    }
}
