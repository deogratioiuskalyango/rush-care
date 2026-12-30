<?php

namespace Botble\RushCare\Domain;

/**
 * Can this batch be sold today? Runs on the server; resources/counter/rules.js runs the same
 * rule on the phone. Both pass tests/fixtures/rules/batch-rules.json.
 *
 * Order of reasons: recalled, expired, then outlet/class. A batch is expired ON its expiry date.
 */
final class BatchRules
{
    /**
     * @param  array{outlet_type: string, drug_class: string, expiry_date: string, blocked_reason: ?string, today: string}  $input  dates as Y-m-d (business date, Africa/Kampala)
     * @return array{allowed: bool, reason: ?string, needs_prescription: bool}
     */
    public static function check(array $input): array
    {
        $reason = match (true) {
            $input['blocked_reason'] === 'recalled' => 'recalled',
            $input['blocked_reason'] !== null => 'blocked',
            $input['expiry_date'] <= $input['today'] => 'expired',
            default => DrugClassPolicy::blockReason($input['outlet_type'], $input['drug_class']),
        };

        return [
            'allowed' => $reason === null,
            'reason' => $reason,
            'needs_prescription' => DrugClassPolicy::needsPrescription($input['outlet_type'], $input['drug_class']),
        ];
    }
}
