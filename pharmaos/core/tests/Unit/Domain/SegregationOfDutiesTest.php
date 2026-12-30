<?php

namespace Tests\Unit\Domain;

use App\Domain\Signing\SegregationOfDuties;
use PHPUnit\Framework\TestCase;

class SegregationOfDutiesTest extends TestCase
{
    public function test_author_cannot_approve_own_record(): void
    {
        $this->assertStringContainsString('author', SegregationOfDuties::refusal('u1', ['author' => ['u1']]));
        $this->assertNull(SegregationOfDuties::refusal('u2', ['author' => ['u1']]));
    }

    public function test_any_conflicting_role_refuses(): void
    {
        $why = SegregationOfDuties::refusal('u3', ['batch recorder' => ['u1'], 'uploader' => ['u3']]);
        $this->assertStringContainsString('uploader', $why);
    }

    public function test_missing_people_in_conflict_lists_are_ignored(): void
    {
        $this->assertNull(SegregationOfDuties::refusal('u1', ['author' => [null]]));
    }

    public function test_multi_signature_records_need_different_people(): void
    {
        $this->assertNotNull(SegregationOfDuties::refusalForRepeatSigner('u1', ['u1']));
        $this->assertNull(SegregationOfDuties::refusalForRepeatSigner('u2', ['u1']));
    }
}
