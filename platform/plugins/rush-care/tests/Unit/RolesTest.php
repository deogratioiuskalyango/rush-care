<?php

namespace Botble\RushCare\Tests\Unit;

use Botble\RushCare\Domain\Roles;
use PHPUnit\Framework\TestCase;

class RolesTest extends TestCase
{
    public function test_attendant_sells_but_cannot_void_or_see_money(): void
    {
        $this->assertTrue(Roles::allows('attendant', 'sell'));
        foreach (['void-sale', 'manage-stock', 'view-owner', 'manage-staff', 'view-audit'] as $ability) {
            $this->assertFalse(Roles::allows('attendant', $ability), $ability);
        }
    }

    public function test_pharmacist_manages_stock_but_not_staff_or_billing(): void
    {
        $this->assertTrue(Roles::allows('pharmacist', 'manage-stock'));
        $this->assertTrue(Roles::allows('pharmacist', 'void-sale'));
        $this->assertFalse(Roles::allows('pharmacist', 'manage-staff'));
        $this->assertFalse(Roles::allows('pharmacist', 'manage-billing'));
    }

    public function test_unknown_role_or_ability_fails_closed(): void
    {
        $this->assertFalse(Roles::allows(null, 'sell'));
        $this->assertFalse(Roles::allows('cleaner', 'sell'));
        $this->assertFalse(Roles::allows('owner', 'launch-rockets'));
    }
}
