<?php

namespace App\Domain\Signing;

/**
 * Who may not sign a record (docs/pharmaos/05-ROLES-PERMISSIONS.md §3).
 * Callers name the people in conflicting roles for their record, e.g. ['author' => [$authorId]].
 */
final class SegregationOfDuties
{
    /**
     * @param  array<string, list<string|null>>  $conflicts  label => user ids who may not sign
     * @return string|null why the signer is refused, or null if allowed
     */
    public static function refusal(string $signerId, array $conflicts): ?string
    {
        foreach ($conflicts as $label => $userIds) {
            if (in_array($signerId, array_filter($userIds), true)) {
                return "You are the {$label} of this record, so someone else has to sign it.";
            }
        }

        return null;
    }

    /**
     * For records that need several signatures by different people (e.g. recall closure).
     *
     * @param  list<string>  $existingSignerIds
     */
    public static function refusalForRepeatSigner(string $signerId, array $existingSignerIds): ?string
    {
        return in_array($signerId, $existingSignerIds, true)
            ? 'You have already signed this record; the next signature must come from someone else.'
            : null;
    }
}
