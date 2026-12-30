<?php

namespace Botble\RushCare\Tests\Unit\Domain;

use Botble\RushCare\Domain\ControlledRegister;
use PHPUnit\Framework\TestCase;

class ControlledRegisterTest extends TestCase
{
    public function test_running_balance_from_opening_and_signed_movements(): void
    {
        $m = fn (string $kind, int $qty) => ['occurred_at' => '2027-01-01 09:00', 'kind' => $kind, 'ref' => 'R', 'batch_no' => 'B1', 'qty' => $qty];
        $rows = ControlledRegister::rows(40, [$m('receive', 100), $m('sale', -30), $m('void', 30), $m('expire', -10)]);

        $this->assertSame([[100, 0, 140], [0, 30, 110], [30, 0, 140], [0, 10, 130]], array_map(fn ($r) => [$r['in'], $r['out'], $r['balance']], $rows));
        $this->assertSame([], ControlledRegister::rows(5, []));
    }
}
