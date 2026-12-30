<?php

namespace Botble\RushCare\Tests\Unit\Domain;

use Botble\RushCare\Domain\DeliveryFlow;
use Botble\RushCare\Domain\ZoneShape;
use PHPUnit\Framework\TestCase;

class DeliveryFlowTest extends TestCase
{
    public function test_allowed_and_blocked_moves(): void
    {
        $this->assertTrue(DeliveryFlow::canMove('pending', 'packed'));
        $this->assertTrue(DeliveryFlow::canMove('out_for_delivery', 'delivered'));
        $this->assertTrue(DeliveryFlow::canMove('failed', 'packed'));
        $this->assertFalse(DeliveryFlow::canMove('pending', 'delivered'));
        $this->assertFalse(DeliveryFlow::canMove('delivered', 'failed'));
        $this->assertFalse(DeliveryFlow::canMove('out_for_delivery', 'cancelled'));
    }

    public function test_otp_check_and_lockout(): void
    {
        $hash = password_hash('0427', PASSWORD_DEFAULT);
        $this->assertSame(['ok' => true, 'locked' => false], DeliveryFlow::checkOtp($hash, ' 0427 ', 0));
        $this->assertSame(['ok' => false, 'locked' => false], DeliveryFlow::checkOtp($hash, '1111', 3));
        $this->assertSame(['ok' => false, 'locked' => true], DeliveryFlow::checkOtp($hash, '1111', 4));
        $this->assertSame(['ok' => false, 'locked' => true], DeliveryFlow::checkOtp($hash, '0427', 5));
        $this->assertMatchesRegularExpression('/^\d{4}$/', DeliveryFlow::newOtp());
    }

    public function test_zone_matching(): void
    {
        $zones = [['id' => 1, 'keywords' => ['Ntinda', 'Kiwatule']], ['id' => 2, 'keywords' => ['Kansanga']]];
        $this->assertSame(1, DeliveryFlow::matchZone('Plot 4, ntinda road, Kampala', $zones));
        $this->assertSame(2, DeliveryFlow::matchZone('KANSANGA near the mosque', $zones));
        $this->assertNull(DeliveryFlow::matchZone('Entebbe', $zones));
    }

    public function test_keep_cold_items_go_only_to_the_matched_zone_when_it_is_cold_chain_ok(): void
    {
        $zones = [
            ['id' => 1, 'keywords' => ['Ntinda'], 'cold_chain_ok' => true],
            ['id' => 2, 'keywords' => ['Kansanga', 'Ntinda Road'], 'cold_chain_ok' => false],
        ];

        $this->assertTrue(DeliveryFlow::coldDeliveryAllowed('Plot 4, Ntinda', $zones));
        $this->assertFalse(DeliveryFlow::coldDeliveryAllowed('Kansanga near the mosque', $zones));
        $this->assertFalse(DeliveryFlow::coldDeliveryAllowed('Entebbe', $zones)); // no zone: no
        $this->assertFalse(DeliveryFlow::coldDeliveryAllowed('', []));
    }

    public function test_a_map_pin_picks_the_zone_drawn_around_it_before_keywords(): void
    {
        // A square around central Kampala with a hole in the middle, and a keyword zone for "ntinda".
        $square = ['type' => 'Polygon', 'coordinates' => [
            [[32.55, 0.30], [32.62, 0.30], [32.62, 0.36], [32.55, 0.36], [32.55, 0.30]],
            [[32.58, 0.32], [32.59, 0.32], [32.59, 0.33], [32.58, 0.33], [32.58, 0.32]],
        ]];
        $zones = [
            ['id' => 'town', 'keywords' => [], 'area' => $square, 'cold_chain_ok' => true],
            ['id' => 'ntinda', 'keywords' => ['ntinda'], 'area' => null, 'cold_chain_ok' => false],
        ];

        $this->assertSame('town', DeliveryFlow::matchZone('Ntinda', $zones, ['lat' => 0.31, 'lng' => 32.56]), 'pin beats the typed area');
        $this->assertSame('ntinda', DeliveryFlow::matchZone('Ntinda', $zones, ['lat' => 0.325, 'lng' => 32.585]), 'pin in the hole falls back to keywords');
        $this->assertSame('ntinda', DeliveryFlow::matchZone('Ntinda', $zones, ['lat' => 1.0, 'lng' => 33.0]), 'pin outside every area falls back');
        $this->assertNull(DeliveryFlow::matchZone('Entebbe', $zones, ['lat' => 1.0, 'lng' => 33.0]));
        $this->assertSame('ntinda', DeliveryFlow::matchZone('Ntinda', $zones), 'no pin: keywords as before');

        $this->assertTrue(DeliveryFlow::coldDeliveryAllowed('Ntinda', $zones, ['lat' => 0.31, 'lng' => 32.56]));
        $this->assertFalse(DeliveryFlow::coldDeliveryAllowed('Ntinda', $zones));
    }

    public function test_multipolygon_and_pin_parsing(): void
    {
        $two = ['type' => 'MultiPolygon', 'coordinates' => [
            [[[0, 0], [1, 0], [1, 1], [0, 1], [0, 0]]],
            [[[5, 5], [6, 5], [6, 6], [5, 6], [5, 5]]],
        ]];
        $this->assertTrue(ZoneShape::contains($two, 5.5, 5.5));
        $this->assertFalse(ZoneShape::contains($two, 3.0, 3.0));
        $this->assertFalse(ZoneShape::contains(null, 0.5, 0.5));

        $this->assertSame(['lat' => 0.347596, 'lng' => 32.58252], ZoneShape::pin('0.3475961', '32.58252'));
        $this->assertNull(ZoneShape::pin('', '32.5'));
        $this->assertNull(ZoneShape::pin('91', '32.5'));
        $this->assertNull(ZoneShape::pin('abc', '1'));
    }
}
