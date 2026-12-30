<?php

namespace Botble\RushCare\Domain;

/**
 * Server re-check of a completed counter sale. It never rejects: it returns flags for the owner.
 * The list price (quantity × unit price) is the ceiling for every line. The phone may send a lower
 * line total (strip and box prices); it can never charge above the list. A discount comes off the
 * subtotal and can't make it negative.
 */
final class SaleCheck
{
    public const METHODS = ['cash', 'mtn_momo', 'airtel_money', 'credit'];

    /**
     * @param  list<array{qty_base_units: int, unit_price_ugx: int, line_total_ugx?: ?int, on_hand: int, rule: array{outlet_type: string, drug_class: string, expiry_date: string, blocked_reason: ?string, today: string}}>  $lines  on_hand = before this line
     * @param  list<array{method: string, amount_ugx: int, tendered_ugx: ?int}>  $payments
     * @return array{total_ugx: int, discount_ugx: int, line_totals: list<int>, line_flags: list<list<string>>, payments: list<array{change_ugx: int}>, flags: list<string>}
     */
    public static function evaluate(array $lines, array $payments, int $discountUgx = 0): array
    {
        $total = Money::ugx(0);
        $lineTotals = [];
        $lineFlags = [];
        foreach ($lines as $line) {
            $list = Money::ugx($line['unit_price_ugx'])->times($line['qty_base_units']);
            $sent = $line['line_total_ugx'] ?? null;
            $flags = [];
            if ($sent !== null && $sent > $list->ugx) {
                $flags[] = 'price_above_list';
            }
            $lineTotal = $sent !== null && $sent >= 0 && $sent <= $list->ugx ? Money::ugx($sent) : $list;
            $total = $total->plus($lineTotal);
            $lineTotals[] = $lineTotal->ugx;

            $rule = BatchRules::check($line['rule']);
            if (! $rule['allowed']) {
                $flags[] = 'rule_violation:'.$rule['reason'];
            }
            if (StockLedger::oversells($line['on_hand'], $line['qty_base_units'])) {
                $flags[] = 'oversold';
            }
            $lineFlags[] = $flags;
        }

        $paid = 0;
        $out = [];
        foreach ($payments as $p) {
            $paid += $p['amount_ugx'];
            $change = $p['method'] === 'cash' && $p['tendered_ugx'] !== null ? max(0, $p['tendered_ugx'] - $p['amount_ugx']) : 0;
            $out[] = ['change_ugx' => $change];
        }

        $flags = array_values(array_unique(array_merge(...$lineFlags ?: [[]])));
        $discount = max(0, $discountUgx);
        if ($discount > $total->ugx) {
            $flags[] = 'discount_too_big';
            $discount = $total->ugx;
        }
        $due = $total->ugx - $discount;
        if ($paid !== $due) {
            $flags[] = 'payment_mismatch';
        }

        return ['total_ugx' => $due, 'discount_ugx' => $discount, 'line_totals' => $lineTotals, 'line_flags' => $lineFlags, 'payments' => $out, 'flags' => $flags];
    }
}
