<?php

namespace Botble\RushCare\Domain;

/**
 * One row of an opening-stock file (CSV or Excel). Pure checks only: matching the product
 * name and the drug-class rule happen in OpeningStockImport, which has the database.
 *
 * Columns (header names, any case): product, price_ugx, reorder_level, batch_no, expiry_date,
 * qty, unit_cost_ugx. Batch columns are all-or-nothing: a row may set a price without stock.
 */
final class OpeningStockRow
{
    public const COLUMNS = ['product', 'price_ugx', 'reorder_level', 'batch_no', 'expiry_date', 'qty', 'unit_cost_ugx'];

    /** Biggest number accepted in a money or quantity cell (guards against pasted phone numbers). */
    private const MAX = 100_000_000;

    /**
     * @param  array<string, mixed>  $row  header => cell
     * @return array{data: array{product: string, price_ugx: int, reorder_level: int, batch: ?array{batch_no: string, expiry_date: string, qty: int, unit_cost_ugx: int}}|null, errors: list<string>}
     */
    public static function parse(array $row, string $today): array
    {
        $cell = fn (string $k): string => trim((string) ($row[$k] ?? ''));
        $errors = [];

        $product = preg_replace('/\s+/', ' ', $cell('product')) ?? '';
        if ($product === '') {
            $errors[] = 'Product name is empty.';
        } elseif (mb_strlen($product) > 200) {
            $errors[] = 'Product name is longer than 200 letters.';
        }

        $price = self::whole($cell('price_ugx'), 'Price', $errors, required: true, min: 1);
        $reorder = self::whole($cell('reorder_level'), 'Reorder level', $errors) ?? 0;

        $batchCells = array_filter([$cell('batch_no'), $cell('expiry_date'), $cell('qty'), $cell('unit_cost_ugx')], fn ($v) => $v !== '');
        $batch = null;
        if ($batchCells !== []) {
            $batchNo = strtoupper($cell('batch_no'));
            if ($batchNo === '' || ! preg_match('/^[A-Z0-9\-\/ ]{1,64}$/', $batchNo)) {
                $errors[] = 'Batch number is missing or has odd characters.';
            }
            $expiry = self::date($cell('expiry_date'));
            if ($expiry === null) {
                $errors[] = 'Expiry date is missing or not a date. Use 2027-03-31 or 31/03/2027.';
            } elseif ($expiry <= $today) {
                $errors[] = "Expiry date {$expiry} has passed. Don't load expired stock; record it as expired instead.";
            }
            $qty = self::whole($cell('qty'), 'Quantity', $errors, required: true, min: 1);
            $cost = self::whole($cell('unit_cost_ugx'), 'Unit cost', $errors, required: true);
            if ($expiry !== null && $qty !== null && $cost !== null && $batchNo !== '') {
                $batch = ['batch_no' => $batchNo, 'expiry_date' => $expiry, 'qty' => $qty, 'unit_cost_ugx' => $cost];
            }
        }

        if ($errors !== [] || $price === null) {
            return ['data' => null, 'errors' => $errors];
        }

        return ['data' => ['product' => $product, 'price_ugx' => $price, 'reorder_level' => $reorder, 'batch' => $batch], 'errors' => []];
    }

    /** @param list<string> $errors */
    private static function whole(string $v, string $label, array &$errors, bool $required = false, int $min = 0): ?int
    {
        $v = str_replace([',', ' ', 'UGX', 'ugx'], '', $v);
        if ($v === '') {
            if ($required) {
                $errors[] = "{$label} is empty.";
            }

            return null;
        }
        if (! ctype_digit($v) || (int) $v < $min || (int) $v > self::MAX) {
            $errors[] = "{$label} must be a whole number".($min > 0 ? " of {$min} or more" : '')." (got \"{$v}\").";

            return null;
        }

        return (int) $v;
    }

    /** "2027-03-31", "31/03/2027" or "31-03-2027" → "2027-03-31". Day comes first, as written in Uganda. */
    public static function date(string $v): ?string
    {
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $v, $m)) {
            [$y, $mo, $d] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        } elseif (preg_match('#^(\d{1,2})[/\-.](\d{1,2})[/\-.](\d{4})$#', $v, $m)) {
            [$d, $mo, $y] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        } else {
            return null;
        }

        return checkdate($mo, $d, $y) ? sprintf('%04d-%02d-%02d', $y, $mo, $d) : null;
    }
}
