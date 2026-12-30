<?php

namespace App\Domain\Products;

/**
 * Clinical content is never trusted until a pharmacist signs it (AGENTS.md: never invent drug facts).
 * Changing any clinical field sends the record back for review.
 */
final class ClinicalReview
{
    public const NEEDS_REVIEW = 'needs_pharmacist_review';

    public const REVIEWED = 'reviewed';

    /** Fields whose change invalidates a pharmacist's review, per record type. */
    public const CLINICAL_FIELDS = [
        'products' => ['generic_name', 'dosage_form', 'strength_text', 'route', 'therapeutic_class', 'components'],
        'substances' => ['inn_name', 'role', 'pharmacopoeia', 'cas_no'],
    ];

    /** @param list<string> $changedFields */
    public static function requiresReReview(string $recordType, array $changedFields): bool
    {
        return array_intersect($changedFields, self::CLINICAL_FIELDS[$recordType] ?? []) !== [];
    }
}
