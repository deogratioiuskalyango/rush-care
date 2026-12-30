<?php

namespace Botble\RushCare\Domain;

/** On hand is the sum of signed movements per batch. */
final class StockLedger
{
    /**
     * @param  iterable<array{batch_id: string, qty_base_units: int}>  $movements
     * @return array<string, int> batch id => on hand
     */
    public static function onHand(iterable $movements): array
    {
        $onHand = [];
        foreach ($movements as $m) {
            $onHand[$m['batch_id']] = ($onHand[$m['batch_id']] ?? 0) + $m['qty_base_units'];
        }

        return $onHand;
    }

    /** A sale of $qty from $onHand leaves the batch below zero. */
    public static function oversells(int $onHand, int $qty): bool
    {
        return $qty > $onHand;
    }
}
