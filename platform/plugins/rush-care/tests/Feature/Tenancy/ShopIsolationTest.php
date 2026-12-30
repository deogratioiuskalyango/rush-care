<?php

namespace Botble\RushCare\Tests\Feature\Tenancy;

use Botble\RushCare\Models\Batch;
use Botble\RushCare\Models\ShopProduct;
use Botble\RushCare\Models\StockMovement;
use Botble\RushCare\Tests\Feature\FeatureTestCase;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use LogicException;

class ShopIsolationTest extends FeatureTestCase
{
    /** @return array{0: string, 1: string} shop A id, shop B's shop-product id */
    private function twoShops(): array
    {
        $a = $this->makeShop(name: 'Shop A');
        $b = $this->makeShop(name: 'Shop B');

        $this->context()->set($b->id, 'owner');
        $bItem = ShopProduct::query()->create(['local_name' => 'B gloves', 'price_per_base_unit_ugx' => 500]);
        $this->context()->set($a->id, 'owner');
        ShopProduct::query()->create(['local_name' => 'A gloves', 'price_per_base_unit_ugx' => 500]);

        return [$a->id, $bItem->id];
    }

    public function test_shop_a_cannot_read_shop_b_rows(): void
    {
        [, $bItemId] = $this->twoShops();

        $this->assertSame(['A gloves'], ShopProduct::query()->pluck('local_name')->all());
        $this->assertNull(ShopProduct::query()->find($bItemId));
    }

    public function test_no_shop_in_context_means_no_rows(): void
    {
        $this->twoShops();
        $this->context()->clear();

        $this->assertSame(0, ShopProduct::query()->count());
    }

    public function test_cannot_create_rows_for_another_shop(): void
    {
        [$aId] = $this->twoShops();
        $other = $this->makeShop(name: 'Shop C');
        $this->context()->set($aId, 'owner');

        $this->expectException(LogicException::class);
        ShopProduct::query()->create(['shop_id' => $other->id, 'local_name' => 'x', 'price_per_base_unit_ugx' => 1]);
    }

    public function test_stock_movements_are_append_only(): void
    {
        [$aId] = $this->twoShops();
        $this->context()->set($aId, 'owner');
        $item = ShopProduct::query()->firstOrFail();
        $batch = Batch::query()->create([
            'shop_product_id' => $item->id, 'batch_no' => 'B1', 'expiry_date' => '2028-01-01', 'unit_cost_ugx' => 100,
        ]);
        $move = StockMovement::query()->create([
            'batch_id' => $batch->id, 'qty_base_units' => 10, 'kind' => 'receive', 'occurred_at' => now(),
        ]);

        try {
            $move->update(['qty_base_units' => 20]);
            $this->fail('update was allowed');
        } catch (LogicException) {
        }

        try {
            $move->delete();
            $this->fail('delete was allowed');
        } catch (LogicException) {
        }

        // The MySQL trigger stops raw queries that skip the model.
        $this->expectException(QueryException::class);
        DB::table('rc_stock_movements')->where('id', $move->id)->update(['qty_base_units' => 20]);
    }
}
