<?php

namespace Botble\RushCare\Domain;

/**
 * The controlled drugs register for one product: a running balance built from stock movements.
 * It is a view over the append-only ledger, never a table of its own, so it can't drift from stock.
 */
final class ControlledRegister
{
    /**
     * @param  int  $opening  balance before the first movement listed
     * @param  list<array{occurred_at: string, kind: string, ref: string, batch_no: string, qty: int}>  $movements  oldest first; qty is signed
     * @return list<array{occurred_at: string, kind: string, ref: string, batch_no: string, in: int, out: int, balance: int}>
     */
    public static function rows(int $opening, array $movements): array
    {
        $balance = $opening;
        $rows = [];
        foreach ($movements as $m) {
            $balance += $m['qty'];
            $rows[] = [
                'occurred_at' => $m['occurred_at'], 'kind' => $m['kind'], 'ref' => $m['ref'], 'batch_no' => $m['batch_no'],
                'in' => max(0, $m['qty']), 'out' => max(0, -$m['qty']), 'balance' => $balance,
            ];
        }

        return $rows;
    }
}
