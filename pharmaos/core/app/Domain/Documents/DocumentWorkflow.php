<?php

namespace App\Domain\Documents;

use DateTimeImmutable;
use DomainException;

/**
 * Life of a controlled document version.
 *
 *   draft → in_review → approved → effective → superseded
 *                     ↘ rejected            ↘ retired
 *
 * A version is never edited after submission; a change means a new version.
 */
final class DocumentWorkflow
{
    public const STATUSES = ['draft', 'in_review', 'approved', 'effective', 'superseded', 'retired', 'rejected'];

    /** Statuses in which a document already has a version being worked on. */
    public const OPEN = ['draft', 'in_review'];

    private const TRANSITIONS = [
        'draft' => ['in_review'],
        'in_review' => ['approved', 'effective', 'rejected'],
        'approved' => ['effective', 'retired'],
        'effective' => ['superseded', 'retired'],
        'superseded' => [],
        'retired' => [],
        'rejected' => [],
    ];

    public static function assertTransition(string $from, string $to): void
    {
        if (! in_array($to, self::TRANSITIONS[$from] ?? [], true)) {
            throw new DomainException("A {$from} version can't become {$to}.");
        }
    }

    /** On approval: effective now if its effective date has come (or none was set), otherwise approved and waiting. */
    public static function statusOnApproval(?DateTimeImmutable $effectiveFrom, DateTimeImmutable $today): string
    {
        return $effectiveFrom === null || $effectiveFrom->format('Y-m-d') <= $today->format('Y-m-d') ? 'effective' : 'approved';
    }

    /** @param list<string> $existingStatuses */
    public static function canStartNewVersion(array $existingStatuses): bool
    {
        return array_intersect($existingStatuses, self::OPEN) === [];
    }

    /** @param list<int> $existingVersions */
    public static function nextVersionNumber(array $existingVersions): int
    {
        return $existingVersions === [] ? 1 : max($existingVersions) + 1;
    }
}
