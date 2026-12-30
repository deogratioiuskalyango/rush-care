<?php

namespace Botble\RushCare\Domain;

/** First expiry, first out. Skips expired, blocked and empty batches; splits across batches. */
final class Fefo
{
    /**
     * @param  list<array{id: string, expiry_date: string, on_hand: int, blocked_reason: ?string}>  $batches
     * @return array{allocations: list<array{batch_id: string, qty: int}>, shortfall: int}
     */
    public static function pick(array $batches, int $qty, string $today): array
    {
        $usable = array_values(array_filter(
            $batches,
            fn (array $b) => $b['blocked_reason'] === null && $b['expiry_date'] > $today && $b['on_hand'] > 0,
        ));
        usort($usable, fn (array $a, array $b) => [$a['expiry_date'], $a['id']] <=> [$b['expiry_date'], $b['id']]);

        $allocations = [];
        $left = $qty;
        foreach ($usable as $batch) {
            if ($left <= 0) {
                break;
            }
            $take = min($left, $batch['on_hand']);
            $allocations[] = ['batch_id' => $batch['id'], 'qty' => $take];
            $left -= $take;
        }

        return ['allocations' => $allocations, 'shortfall' => max(0, $left)];
    }
}
