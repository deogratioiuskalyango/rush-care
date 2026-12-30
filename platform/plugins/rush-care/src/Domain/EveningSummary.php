<?php

namespace Botble\RushCare\Domain;

use DateTimeImmutable;
use DateTimeZone;

/**
 * The owner's evening message: figures from plain arrays, then a WhatsApp text and an SMS of at most
 * two segments. Wording comes from a translator so it stays in the lang file; this class only counts.
 */
final class EveningSummary
{
    public const SMS_MAX = 306; // two GSM-7 segments of 153

    public const STALE_AFTER = '15:00'; // a counter that hasn't synced since then makes the figures partial

    /**
     * @param  array{shop: string, date: string, timezone?: string, sales: array{count: int, total: int},
     *   by_method: array<string, int>, cash_expected: int, cash_counted: int|null,
     *   voids: array{count: int, total: int}, discounts: array{count: int, total: int}, adjustments: int,
     *   low_stock: list<string>, expiring_90: int, credit_owed: int, antimicrobial_sales: int, oversold: int,
     *   last_sync: string|null}  $d
     * @return array<string, mixed>
     */
    public static function build(array $d): array
    {
        $tz = new DateTimeZone($d['timezone'] ?? 'Africa/Kampala');
        $sync = $d['last_sync'] === null ? null : (new DateTimeImmutable($d['last_sync']))->setTimezone($tz);
        $cutoff = new DateTimeImmutable($d['date'].' '.self::STALE_AFTER, $tz);
        $variance = $d['cash_counted'] === null ? null : CashCount::variance($d['cash_counted'], $d['cash_expected']);
        $m = $d['by_method'] + ['cash' => 0, 'mtn_momo' => 0, 'airtel_money' => 0, 'credit' => 0];

        return [
            'shop' => $d['shop'],
            'date' => $d['date'],
            'sales_count' => $d['sales']['count'],
            'sales_total' => $d['sales']['total'],
            'cash' => $m['cash'],
            'momo' => $m['mtn_momo'] + $m['airtel_money'],
            'credit' => $m['credit'],
            'cash_expected' => $d['cash_expected'],
            'cash_counted' => $d['cash_counted'],
            'cash_variance' => $variance,
            'cash_status' => $variance === null ? 'not_counted' : CashCount::status($variance),
            'voids' => $d['voids'],
            'discounts' => $d['discounts'],
            'adjustments' => $d['adjustments'],
            'low_stock' => $d['low_stock'],
            'expiring_90' => $d['expiring_90'],
            'credit_owed' => $d['credit_owed'],
            'antimicrobial_sales' => $d['antimicrobial_sales'],
            'oversold' => $d['oversold'],
            'last_sync' => $sync?->format('H:i'),
            'stale' => $sync === null || $sync < $cutoff,
        ];
    }

    /**
     * WhatsApp body, one fact per line. Lines with nothing to report are left out.
     *
     * @param  array<string, mixed>  $p  from build()
     * @param  callable(string, array<string, string|int>): string  $t
     */
    public static function text(array $p, callable $t): string
    {
        $u = fn (int $v) => Money::format($v);
        $lines = [
            $t('head', ['shop' => $p['shop'], 'date' => (new DateTimeImmutable($p['date']))->format('j M')]),
            $t('sales', ['count' => $p['sales_count'], 'total' => $u($p['sales_total'])]),
            $t('methods', ['cash' => $u($p['cash']), 'momo' => $u($p['momo']), 'credit' => $u($p['credit'])]),
            match ($p['cash_status']) {
                'not_counted' => $t('cash_not_counted', ['expected' => $u($p['cash_expected'])]),
                'ok' => $t('cash_ok', ['counted' => $u($p['cash_counted'])]),
                default => $t('cash_'.$p['cash_status'], ['counted' => $u($p['cash_counted']), 'diff' => $u(abs($p['cash_variance']))]),
            },
        ];
        if ($p['voids']['count'] + $p['discounts']['count'] + $p['adjustments'] > 0) {
            $lines[] = $t('changes', ['voids' => $p['voids']['count'], 'voided' => $u($p['voids']['total']), 'discounts' => $p['discounts']['count'], 'discounted' => $u($p['discounts']['total']), 'adjustments' => $p['adjustments']]);
        }
        if ($p['low_stock'] !== []) {
            $more = count($p['low_stock']) - 3;
            $lines[] = $t('low_stock', ['names' => implode(', ', array_slice($p['low_stock'], 0, 3)).($more > 0 ? " (+{$more})" : '')]);
        }
        foreach (['expiring_90' => 'expiring', 'antimicrobial_sales' => 'antimicrobial', 'oversold' => 'oversold'] as $key => $label) {
            if ($p[$key] > 0) {
                $lines[] = $t($label, ['count' => $p[$key]]);
            }
        }
        if ($p['credit_owed'] > 0) {
            $lines[] = $t('credit_owed', ['total' => $u($p['credit_owed'])]);
        }
        if ($p['stale']) {
            $lines[] = $p['last_sync'] === null ? $t('never_synced', []) : $t('stale', ['time' => $p['last_sync']]);
        }

        return implode("\n", $lines);
    }

    /**
     * SMS fallback: the same facts squeezed onto one line, plain ASCII (GSM-7 safe), cut to two segments.
     *
     * @param  array<string, mixed>  $p
     * @param  callable(string, array<string, string|int>): string  $t
     */
    public static function sms(array $p, callable $t): string
    {
        $n = fn (int $v) => number_format($v);
        $parts = [
            $t('sms_head', ['shop' => mb_substr($p['shop'], 0, 30), 'date' => (new DateTimeImmutable($p['date']))->format('j M'), 'count' => $p['sales_count'], 'total' => $n($p['sales_total'])]),
            $t('sms_methods', ['cash' => $n($p['cash']), 'momo' => $n($p['momo']), 'credit' => $n($p['credit'])]),
            $p['cash_status'] === 'not_counted' ? $t('sms_not_counted', []) : $t('sms_cash_'.$p['cash_status'], ['diff' => $n(abs((int) $p['cash_variance']))]),
            $t('sms_changes', ['voids' => $p['voids']['count'], 'discounts' => $p['discounts']['count'], 'low' => count($p['low_stock']), 'expiring' => $p['expiring_90']]),
        ];
        if ($p['credit_owed'] > 0) {
            $parts[] = $t('sms_owed', ['total' => $n($p['credit_owed'])]);
        }
        if ($p['stale']) {
            $parts[] = $p['last_sync'] === null ? $t('sms_never_synced', []) : $t('sms_stale', ['time' => $p['last_sync']]);
        }

        return mb_substr(self::gsm(implode(' ', $parts)), 0, self::SMS_MAX);
    }

    /** Characters outside plain printable ASCII would switch the SMS to UCS-2 (70 chars a segment). */
    private static function gsm(string $s): string
    {
        $ascii = function_exists('iconv') ? (string) @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s) : $s;

        return (string) preg_replace('/[^\x20-\x7E]/', '', $ascii);
    }
}
