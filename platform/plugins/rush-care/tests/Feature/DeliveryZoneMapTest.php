<?php

namespace Botble\RushCare\Tests\Feature;

use Botble\ACL\Models\User;
use Botble\RushCare\Models\DeliveryZone;
use Botble\RushCare\Models\Shop;

class DeliveryZoneMapTest extends FeatureTestCase
{
    private const AREA = ['type' => 'Polygon', 'coordinates' => [[[32.6, 0.4], [32.68, 0.4], [32.68, 0.33], [32.6, 0.33]]]];

    private function admin(): User
    {
        $admin = $this->makeMember($this->makeShop(Shop::DRUG_SHOP, 'Zones'), 'owner');
        $admin->forceFill(['super_user' => 1])->save();

        return $admin;
    }

    public function test_draws_a_new_zone_and_reshapes_it(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->post(route('rush-care.zones.store'), [
            'name' => 'Test Nakawa map', 'keywords' => 'Ntinda, Kiwatule', 'color' => '#2563EB', 'area' => json_encode(self::AREA),
        ])->assertRedirect();

        $zone = DeliveryZone::query()->where('name', 'Test Nakawa map')->firstOrFail();
        $this->assertSame('Polygon', $zone->area['type']);
        $this->assertCount(5, $zone->area['coordinates'][0]); // closed by the server
        $this->assertSame('#2563EB', $zone->color);

        $moved = self::AREA;
        $moved['coordinates'][0][0] = [32.57, 0.43];
        $this->actingAs($admin)->post(route('rush-care.zones.update', $zone), [
            'name' => 'Test Nakawa map', 'keywords' => 'Ntinda, Kiwatule, Naguru', 'color' => '#0F766E', 'area' => json_encode($moved),
        ])->assertRedirect(route('rush-care.zones.index', ['zone' => $zone->id]));

        $zone->refresh();
        $this->assertSame([32.57, 0.43], $zone->area['coordinates'][0][0]);
        $this->assertSame(['Ntinda', 'Kiwatule', 'Naguru'], $zone->keywords);

        $this->actingAs($admin)->get(route('rush-care.zones.index', ['zone' => $zone->id]))
            ->assertOk()->assertSee('Test Nakawa map')->assertSee('Drawn on map')->assertSee('leaflet-geoman', false);
    }

    public function test_clearing_the_shape_keeps_the_zone(): void
    {
        $zone = DeliveryZone::query()->create(['name' => 'Test clear', 'keywords' => ['Kira'], 'area' => self::AREA, 'order' => 0]);
        $this->actingAs($this->admin())->post(route('rush-care.zones.update', $zone), ['name' => 'Test clear', 'keywords' => 'Kira', 'area' => ''])
            ->assertRedirect();
        $this->assertNull($zone->refresh()->area);
    }

    public function test_rejects_a_broken_shape_or_unknown_colour(): void
    {
        $admin = $this->admin();
        $zone = DeliveryZone::query()->create(['name' => 'Test reject', 'keywords' => ['Kira'], 'area' => self::AREA, 'order' => 0]);

        $this->actingAs($admin)->post(route('rush-care.zones.update', $zone), [
            'name' => 'Test reject', 'keywords' => 'Kira', 'area' => json_encode(['type' => 'Point', 'coordinates' => [32.5, 0.3]]),
        ])->assertSessionHasErrors('area');
        $this->actingAs($admin)->post(route('rush-care.zones.update', $zone), [
            'name' => 'Test reject', 'keywords' => 'Kira', 'color' => 'red; background:url(x)',
        ])->assertSessionHasErrors('color');

        $this->assertSame(self::AREA['coordinates'][0][0], $zone->refresh()->area['coordinates'][0][0]);
    }

    public function test_staff_without_the_permission_cannot_edit_zones(): void
    {
        $zone = DeliveryZone::query()->create(['name' => 'Test guard', 'keywords' => ['Kira'], 'order' => 0]);
        $clerk = $this->makeMember($this->makeShop(), 'attendant');

        $this->actingAs($clerk)->post(route('rush-care.zones.update', $zone), ['name' => 'Hijacked', 'keywords' => 'x'])->assertRedirect(); // Botble refuses with a redirect
        $this->assertSame('Test guard', $zone->refresh()->name);
    }
}
