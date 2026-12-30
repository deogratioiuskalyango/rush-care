<?php

namespace Botble\RushCare\Tests\Unit\Domain;

use Botble\RushCare\Domain\OpeningStockRow;
use PHPUnit\Framework\TestCase;

class OpeningStockRowTest extends TestCase
{
    private const TODAY = '2026-12-15';

    public function test_full_row_parses_to_integers(): void
    {
        $r = OpeningStockRow::parse(['product' => ' Paracetamol  500 mg tablets ', 'price_ugx' => '1,000', 'reorder_level' => '50',
            'batch_no' => 'pcm-01', 'expiry_date' => '31/03/2027', 'qty' => '300', 'unit_cost_ugx' => 'UGX 60'], self::TODAY);

        $this->assertSame([], $r['errors']);
        $this->assertSame(['product' => 'Paracetamol 500 mg tablets', 'price_ugx' => 1000, 'reorder_level' => 50,
            'batch' => ['batch_no' => 'PCM-01', 'expiry_date' => '2027-03-31', 'qty' => 300, 'unit_cost_ugx' => 60]], $r['data']);
    }

    public function test_price_only_row_has_no_batch(): void
    {
        $r = OpeningStockRow::parse(['product' => 'Cotton wool 100 g', 'price_ugx' => '3000'], self::TODAY);
        $this->assertNotNull($r['data']);
        $this->assertNull($r['data']['batch']);
        $this->assertSame(0, $r['data']['reorder_level']);
    }

    public function test_bad_rows_explain_every_problem(): void
    {
        $r = OpeningStockRow::parse(['product' => '', 'price_ugx' => '12.5', 'batch_no' => 'A1', 'expiry_date' => '2026-12-15', 'qty' => '-3'], self::TODAY);

        $this->assertNull($r['data']);
        $this->assertCount(5, $r['errors']); // name, price, expiry passed, qty, unit cost empty
        $this->assertStringContainsString('has passed', implode(' ', $r['errors']));
    }

    public function test_dates(): void
    {
        $this->assertSame('2027-01-05', OpeningStockRow::date('5/1/2027'));
        $this->assertSame('2027-01-05', OpeningStockRow::date('2027-01-05'));
        $this->assertNull(OpeningStockRow::date('31/02/2027'));
        $this->assertNull(OpeningStockRow::date('Jan 2027'));
    }

    public function test_phone_number_in_price_is_refused(): void
    {
        $r = OpeningStockRow::parse(['product' => 'X', 'price_ugx' => '0772123456'], self::TODAY);
        $this->assertNull($r['data']);
    }
}
