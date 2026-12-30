<?php

namespace Tests\Unit\Domain;

use App\Domain\Documents\DocumentWorkflow;
use DateTimeImmutable;
use DomainException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class DocumentWorkflowTest extends TestCase
{
    public static function allowed(): array
    {
        return [['draft', 'in_review'], ['in_review', 'effective'], ['in_review', 'approved'], ['in_review', 'rejected'],
            ['approved', 'effective'], ['effective', 'superseded'], ['effective', 'retired']];
    }

    public static function refused(): array
    {
        return [['draft', 'effective'], ['draft', 'approved'], ['rejected', 'in_review'], ['superseded', 'effective'],
            ['effective', 'draft'], ['in_review', 'draft']];
    }

    #[DataProvider('allowed')]
    public function test_allowed_transitions(string $from, string $to): void
    {
        DocumentWorkflow::assertTransition($from, $to);
        $this->addToAssertionCount(1);
    }

    #[DataProvider('refused')]
    public function test_refused_transitions(string $from, string $to): void
    {
        $this->expectException(DomainException::class);
        DocumentWorkflow::assertTransition($from, $to);
    }

    public function test_approval_is_effective_now_unless_dated_later(): void
    {
        $today = new DateTimeImmutable('2026-12-14');
        $this->assertSame('effective', DocumentWorkflow::statusOnApproval(null, $today));
        $this->assertSame('effective', DocumentWorkflow::statusOnApproval(new DateTimeImmutable('2026-12-14'), $today));
        $this->assertSame('approved', DocumentWorkflow::statusOnApproval(new DateTimeImmutable('2027-01-01'), $today));
    }

    public function test_only_one_open_version_at_a_time(): void
    {
        $this->assertTrue(DocumentWorkflow::canStartNewVersion(['effective', 'superseded']));
        $this->assertFalse(DocumentWorkflow::canStartNewVersion(['effective', 'draft']));
        $this->assertFalse(DocumentWorkflow::canStartNewVersion(['in_review']));
    }

    public function test_version_numbers_increase(): void
    {
        $this->assertSame(1, DocumentWorkflow::nextVersionNumber([]));
        $this->assertSame(4, DocumentWorkflow::nextVersionNumber([1, 3, 2]));
    }
}
