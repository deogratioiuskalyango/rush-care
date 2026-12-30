<?php

namespace Tests\Unit\Domain\Assistant;

use App\Domain\Assistant\CitationGuard;
use PHPUnit\Framework\TestCase;

class CitationGuardTest extends TestCase
{
    private const ALLOWED = ['product:p1' => 'Test substance A tablets', 'document:d1' => 'SOP-001 Cleaning'];

    public function test_keeps_answer_with_allowed_citations(): void
    {
        $out = CitationGuard::apply(['answer' => 'Two records match.', 'confidence' => 'medium',
            'citations' => [['entity' => 'product', 'id' => 'p1'], ['entity' => 'document', 'id' => 'd1']]], self::ALLOWED);

        $this->assertTrue($out['answered']);
        $this->assertSame('medium', $out['confidence']);
        $this->assertSame(['Test substance A tablets', 'SOP-001 Cleaning'], array_column($out['citations'], 'label'));
    }

    public function test_withholds_answer_with_no_citations(): void
    {
        $out = CitationGuard::apply(['answer' => 'Sales will double next month.', 'confidence' => 'high'], self::ALLOWED);

        $this->assertFalse($out['answered']);
        $this->assertNull($out['answer']);
        $this->assertSame('none', $out['confidence']);
        $this->assertSame(CitationGuard::NO_ANSWER, $out['limitations'][0]);
    }

    public function test_drops_citations_outside_the_users_context(): void
    {
        // Another org's record, or one the user lacks permission for, is never in $allowed.
        $out = CitationGuard::apply(['answer' => 'See record.', 'citations' => [['entity' => 'product', 'id' => 'other-org']]], self::ALLOWED);

        $this->assertFalse($out['answered']);
        $this->assertSame([], $out['citations']);
    }

    public function test_dedupes_and_ignores_malformed_citations(): void
    {
        $out = CitationGuard::apply(['answer' => 'x', 'citations' => [
            ['entity' => 'product', 'id' => 'p1'], ['entity' => 'product', 'id' => 'p1'], ['id' => 'p1'], ['entity' => ['product'], 'id' => 'p1'],
        ]], self::ALLOWED);

        $this->assertCount(1, $out['citations']);
    }

    public function test_unknown_confidence_falls_back_to_low(): void
    {
        $out = CitationGuard::apply(['answer' => 'x', 'confidence' => 'certain', 'citations' => [['entity' => 'document', 'id' => 'd1']]], self::ALLOWED);

        $this->assertSame('low', $out['confidence']);
    }

    public function test_blank_answer_is_withheld_even_with_citations(): void
    {
        $out = CitationGuard::apply(['answer' => '  ', 'citations' => [['entity' => 'document', 'id' => 'd1']]], self::ALLOWED);

        $this->assertFalse($out['answered']);
    }
}
