<?php

namespace Botble\RushCare\Domain;

/**
 * Which outlet may stock and sell which NDA class. Mirrored in resources/counter/rules.js.
 * Source: docs/COMPLIANCE.md and the uganda-pharmacy-domain skill. VERIFY against the
 * current NDA schedules before pilots (Human task 6).
 */
final class DrugClassPolicy
{
    public const CLASSES = ['A', 'B1', 'B2', 'C', 'EXEMPT', 'NON_MEDICINE', 'UNCLASSIFIED'];

    private const DRUG_SHOP_ALLOWED = ['C', 'EXEMPT', 'NON_MEDICINE'];

    /** Null when allowed, else the reason code. Unknown outlet types and classes fail closed. */
    public static function blockReason(string $outletType, string $drugClass): ?string
    {
        if (! in_array($drugClass, self::CLASSES, true)) {
            return 'unclassified';
        }

        return match ($outletType) {
            'retail_pharmacy' => null,
            'drug_shop' => match (true) {
                in_array($drugClass, self::DRUG_SHOP_ALLOWED, true) => null,
                $drugClass === 'UNCLASSIFIED' => 'unclassified',
                default => 'class_not_allowed',
            },
            default => 'class_not_allowed',
        };
    }

    public static function canStock(string $outletType, string $drugClass): bool
    {
        return self::blockReason($outletType, $drugClass) === null;
    }

    /** Class A and B1 need a prescription in a pharmacy (captured in Phase 4). */
    public static function needsPrescription(string $outletType, string $drugClass): bool
    {
        return $outletType === 'retail_pharmacy' && in_array($drugClass, ['A', 'B1'], true);
    }
}
