<?php

namespace Botble\RushCare\Tests\Unit\Domain;

use Botble\RushCare\Domain\BatchRules;
use Botble\RushCare\Domain\Fefo;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** The same vectors run in tests/js/rules.test.mjs. Change a rule = change a vector. */
class RuleVectorsTest extends TestCase
{
    /** @return array<string, array{0: array<string, mixed>, 1: array<string, mixed>}> */
    private static function load(string $file): array
    {
        $vectors = json_decode((string) file_get_contents(__DIR__.'/../../fixtures/rules/'.$file), true, flags: JSON_THROW_ON_ERROR);
        $cases = [];
        foreach ($vectors as $v) {
            $cases[$v['name']] = [$v['input'], $v['expected']];
        }

        return $cases;
    }

    /** @return array<string, array{0: array<string, mixed>, 1: array<string, mixed>}> */
    public static function batchRules(): array
    {
        return self::load('batch-rules.json');
    }

    /** @return array<string, array{0: array<string, mixed>, 1: array<string, mixed>}> */
    public static function fefo(): array
    {
        return self::load('fefo.json');
    }

    /**
     * @param  array<string, mixed>  $input
     * @param  array<string, mixed>  $expected
     */
    #[DataProvider('batchRules')]
    public function test_batch_rules(array $input, array $expected): void
    {
        $this->assertSame($expected, BatchRules::check($input));
    }

    /**
     * @param  array<string, mixed>  $input
     * @param  array<string, mixed>  $expected
     */
    #[DataProvider('fefo')]
    public function test_fefo(array $input, array $expected): void
    {
        $this->assertSame($expected, Fefo::pick($input['batches'], $input['qty'], $input['today']));
    }
}
