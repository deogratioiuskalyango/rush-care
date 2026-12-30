<?php

namespace Botble\RushCare\Tests\Unit\Domain;

use Botble\RushCare\Domain\PinPolicy;
use PHPUnit\Framework\TestCase;

/** Same vectors as tests/js/pin.test.mjs. */
class PinVectorsTest extends TestCase
{
    public function test_vectors(): void
    {
        $v = json_decode((string) file_get_contents(__DIR__.'/../../fixtures/rules/pin.json'), true, flags: JSON_THROW_ON_ERROR);

        foreach ($v['hash'] as $c) {
            $this->assertSame($c['expected'], PinPolicy::hash($c['input']['pin'], $c['input']['salt'], $c['input']['iterations']), $c['name']);
        }
        foreach ($v['weak'] as $c) {
            $this->assertSame($c['expected'], PinPolicy::weakReason($c['input']), $c['name']);
        }
        foreach ($v['lockout'] as $c) {
            $s = array_reduce($c['input']['tries'], fn ($st, $ok) => PinPolicy::after($st, $ok, $c['input']['now']), $c['input']['start']);
            $this->assertSame($c['expected']['state'], $s, $c['name']);
            $this->assertSame($c['expected']['locked_ms'], PinPolicy::lockedFor($s, $c['input']['now']), $c['name']);
        }
    }
}
