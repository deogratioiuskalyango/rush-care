<?php

namespace Tests\Unit\Domain;

use App\Domain\Audit\AuditChain;
use App\Domain\Support\CanonicalJson;
use PHPUnit\Framework\TestCase;

class AuditChainTest extends TestCase
{
    private function stream(int $n): array
    {
        $events = [];
        $prev = AuditChain::GENESIS;
        for ($i = 0; $i < $n; $i++) {
            $e = ['id' => "e{$i}", 'org_id' => 'o', 'entity_type' => 'facility', 'entity_id' => 'f1', 'action' => 'updated',
                'before' => ['name' => "v{$i}"], 'after' => ['name' => 'v'.($i + 1)], 'reason' => null, 'user_id' => 'u', 'at' => "2026-12-14T10:00:0{$i}.000000Z"];
            $e['prev_hash'] = $prev;
            $e['hash'] = $prev = AuditChain::hash($prev, $e);
            $events[] = $e;
        }

        return $events;
    }

    public function test_intact_stream_verifies(): void
    {
        $this->assertNull(AuditChain::firstBreak($this->stream(5)));
    }

    public function test_edited_event_is_detected(): void
    {
        $s = $this->stream(5);
        $s[2]['after'] = ['name' => 'tampered'];
        $this->assertSame(2, AuditChain::firstBreak($s));
    }

    public function test_removed_event_is_detected(): void
    {
        $s = $this->stream(5);
        unset($s[1]);
        $this->assertSame(1, AuditChain::firstBreak($s));
    }

    public function test_rehashing_one_event_still_breaks_the_next(): void
    {
        $s = $this->stream(4);
        $s[1]['after'] = ['name' => 'tampered'];
        $s[1]['hash'] = AuditChain::hash($s[1]['prev_hash'], $s[1]);
        $this->assertSame(2, AuditChain::firstBreak($s));
    }

    public function test_canonical_json_ignores_key_order_and_number_formatting(): void
    {
        $this->assertSame(CanonicalJson::encode(['b' => 1, 'a' => ['y' => 2.5, 'x' => true]]),
            CanonicalJson::encode(['a' => ['x' => true, 'y' => '2.5'], 'b' => 1]));
    }

    public function test_fields_outside_the_hashed_set_do_not_matter(): void
    {
        $s = $this->stream(1);
        $s[0]['seq'] = 999;
        $this->assertNull(AuditChain::firstBreak($s));
    }
}
