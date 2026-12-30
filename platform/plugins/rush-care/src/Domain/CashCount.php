<?php

namespace Botble\RushCare\Domain;

/**
 * Cash that should be in the drawer at closing. Cash payment rows already hold what the shop kept
 * (tendered minus change), so expected = cash kept from sales that weren't voided + cash repayments
 * on credit. Variance = counted − expected: negative means cash is missing.
 */
final class CashCount
{
    /**
     * @param  list<int>  $cashKept  amount_ugx of cash payments on live (not voided) sales
     * @param  list<int>  $cashRepaid  credit repayments taken in cash
     */
    public static function expected(array $cashKept, array $cashRepaid = []): int
    {
        return array_reduce([...$cashKept, ...$cashRepaid], fn (int $c, int $v) => Money::ugx($c)->plus(Money::ugx($v))->ugx, 0);
    }

    public static function variance(int $counted, int $expected): int
    {
        return $counted - $expected;
    }

    /** ok | short | over. A small tolerance would hide theft, so any difference counts. */
    public static function status(int $variance): string
    {
        return $variance === 0 ? 'ok' : ($variance < 0 ? 'short' : 'over');
    }
}
