<?php

namespace Botble\RushCare\Tests\Unit\Domain;

use Botble\RushCare\Domain\CashCount;
use Botble\RushCare\Domain\CreditBook;
use Botble\RushCare\Domain\EveningSummary;
use PHPUnit\Framework\TestCase;

class OwnerControlRulesTest extends TestCase
{
    /** The real copy, with Laravel-style :placeholders. */
    private function t(): callable
    {
        $lines = (require __DIR__.'/../../../resources/lang/en/counter.php')['summary'];

        return function (string $key, array $r) use ($lines): string {
            uksort($r, fn ($a, $b) => strlen($b) <=> strlen($a));
            $out = $lines[$key];
            foreach ($r as $k => $v) {
                $out = str_replace(':'.$k, (string) $v, $out);
            }

            return $out;
        };
    }

    /** @return array<string, mixed> */
    private function day(array $over = []): array
    {
        return $over + [
            'shop' => 'Kasese Road Drug Shop', 'date' => '2026-12-15',
            'sales' => ['count' => 23, 'total' => 412000],
            'by_method' => ['cash' => 250000, 'mtn_momo' => 100000, 'airtel_money' => 50000, 'credit' => 12000],
            'cash_expected' => 255000, 'cash_counted' => 253000,
            'voids' => ['count' => 2, 'total' => 15000], 'discounts' => ['count' => 1, 'total' => 1000], 'adjustments' => 3,
            'low_stock' => ['Paracetamol 500 mg', 'ORS', 'Cotton wool', 'Gloves', 'Zinc'],
            'expiring_90' => 4, 'credit_owed' => 120000, 'antimicrobial_sales' => 5, 'oversold' => 1,
            'last_sync' => '2026-12-15T16:40:00Z', // 19:40 Kampala
        ];
    }

    public function test_cash_count(): void
    {
        $expected = CashCount::expected([5000, 12000, 3000], [2000]);
        $this->assertSame(22000, $expected);
        $this->assertSame(-1500, CashCount::variance(20500, $expected));
        $this->assertSame(['short', 'ok', 'over'], [CashCount::status(-1), CashCount::status(0), CashCount::status(1)]);
        $this->assertSame(0, CashCount::expected([]));
    }

    public function test_credit_balance_and_reminder_rules(): void
    {
        $this->assertSame(7000, CreditBook::balance([10000, 2000], [5000]));
        $this->assertSame('no_consent', CreditBook::reminderBlock(null, '+256772123456', 7000));
        $this->assertSame('no_phone', CreditBook::reminderBlock('2026-12-01', null, 7000));
        $this->assertSame('nothing_owed', CreditBook::reminderBlock('2026-12-01', '+256772123456', 0));
        $this->assertNull(CreditBook::reminderBlock('2026-12-01', '+256772123456', 7000));
        $this->assertSame('+256772123456', CreditBook::phone('0772 123 456'));
        $long = CreditBook::reminderText(str_repeat('Shop', 20), 'Mugisha Robert Kato Byaruhanga', 999999999);
        $this->assertLessThanOrEqual(160, strlen($long));
        $this->assertStringEndsWith('Reply STOP to stop.', $long);
        $this->assertStringContainsString('UGX 999,999,999', $long);
    }

    public function test_summary_figures(): void
    {
        $p = EveningSummary::build($this->day());
        $this->assertSame([412000, 250000, 150000, 12000], [$p['sales_total'], $p['cash'], $p['momo'], $p['credit']]);
        $this->assertSame([-2000, 'short'], [$p['cash_variance'], $p['cash_status']]);
        $this->assertSame(['19:40', false], [$p['last_sync'], $p['stale']]);

        $stale = EveningSummary::build($this->day(['last_sync' => '2026-12-15T08:02:00Z', 'cash_counted' => null]));
        $this->assertSame(['11:02', true, 'not_counted', null], [$stale['last_sync'], $stale['stale'], $stale['cash_status'], $stale['cash_variance']]);
        $this->assertTrue(EveningSummary::build($this->day(['last_sync' => null]))['stale']);
    }

    public function test_summary_text(): void
    {
        $text = EveningSummary::text(EveningSummary::build($this->day()), $this->t());
        $this->assertStringContainsString('Sales: 23, total UGX 412,000', $text);
        $this->assertStringContainsString('Short by UGX 2,000', $text);
        $this->assertStringContainsString('Low stock: Paracetamol 500 mg, ORS, Cotton wool (+2)', $text);
        $this->assertStringNotContainsString('Last sync', $text);

        $quiet = EveningSummary::text(EveningSummary::build($this->day([
            'voids' => ['count' => 0, 'total' => 0], 'discounts' => ['count' => 0, 'total' => 0], 'adjustments' => 0,
            'low_stock' => [], 'expiring_90' => 0, 'credit_owed' => 0, 'antimicrobial_sales' => 0, 'oversold' => 0,
            'last_sync' => '2026-12-15T07:00:00Z',
        ])), $this->t());
        $this->assertSame(5, count(explode("\n", $quiet)));
        $this->assertStringContainsString('Last sync 10:00', $quiet);
    }

    public function test_sms_stays_within_two_plain_segments_with_worst_case_data(): void
    {
        $worst = $this->day([
            'shop' => 'Nyakasura Mother & Child Community Pharmacy & Drug Shop — Fort Portal Branch Café',
            'sales' => ['count' => 9999, 'total' => 9999999],
            'by_method' => ['cash' => 9999999, 'mtn_momo' => 9999999, 'airtel_money' => 9999999, 'credit' => 9999999],
            'cash_counted' => 1, 'credit_owed' => 9999999, 'last_sync' => '2026-12-15T05:00:00Z',
        ]);
        $sms = EveningSummary::sms(EveningSummary::build($worst), $this->t());
        $this->assertLessThanOrEqual(EveningSummary::SMS_MAX, strlen($sms));
        $this->assertMatchesRegularExpression('/^[\x20-\x7E]+$/', $sms);
        $this->assertStringContainsString('Cash SHORT', $sms);
    }
}
