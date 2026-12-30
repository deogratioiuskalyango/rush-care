<?php

namespace Botble\RushCare\Services;

use Botble\RushCare\Domain\DrugClassPolicy;
use Botble\RushCare\Domain\PackUnits;
use Botble\RushCare\Models\AuditLog;
use Botble\RushCare\Models\Batch;
use Botble\RushCare\Models\Shop;
use Botble\RushCare\Models\ShopProduct;
use Botble\RushCare\Models\StockMovement;
use Botble\RushCare\Models\Supplier;
use Botble\RushCare\Support\ShopContext;
use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class StockService
{
    public function __construct(private ShopContext $context) {}

    public function shop(): Shop
    {
        return Shop::query()->findOrFail($this->context->requireShopId());
    }

    /**
     * Record a delivery: batch (new or existing) + a `receive` movement + an audit row.
     *
     * @param  array{shop_product_id: string, batch_no: string, expiry_date: string, pack: string, qty: int, pack_cost_ugx: int, supplier?: ?string}  $in
     *
     * @throws DomainException with a sentence for the user
     */
    public function receive(array $in, int $userId): StockMovement
    {
        $item = ShopProduct::query()->with('product.packUnits')->findOrFail($in['shop_product_id']);
        if (! DrugClassPolicy::canStock($this->shop()->outlet_type, $item->drugClass())) {
            throw new DomainException(trans('plugins/rush-care::counter.stock_in.class_refused'));
        }

        $perPack = $this->baseUnitsPerPack($item, $in['pack']);
        $qty = PackUnits::toBase($in['qty'], $perPack);
        $unitCost = PackUnits::unitCost($in['pack_cost_ugx'], $perPack);

        $recallId = RecallService::recallFor($item->product_id, $in['batch_no']);

        $movement = DB::transaction(function () use ($in, $item, $qty, $unitCost, $userId, $recallId): StockMovement {
            $supplierId = filled($in['supplier'] ?? null)
                ? Supplier::query()->firstOrCreate(['name' => trim((string) $in['supplier'])])->id
                : null;

            $batch = Batch::query()->where('shop_product_id', $item->id)->where('batch_no', $in['batch_no'])->lockForUpdate()->first();
            if ($batch && $batch->expiry_date->toDateString() !== $in['expiry_date']) {
                throw new DomainException(trans('plugins/rush-care::counter.stock_in.expiry_mismatch', ['date' => $batch->expiry_date->format('j M Y')]));
            }
            $batch ??= Batch::query()->create([
                'shop_product_id' => $item->id, 'batch_no' => $in['batch_no'], 'expiry_date' => $in['expiry_date'],
                'unit_cost_ugx' => $unitCost, 'supplier_id' => $supplierId,
                // A batch already under recall arrives blocked: it is counted in, never sellable.
                'blocked_reason' => $recallId === null ? null : 'recalled', 'recall_id' => $recallId,
            ]);

            $movement = StockMovement::query()->create([
                'batch_id' => $batch->id, 'qty_base_units' => $qty, 'kind' => 'receive', 'ref_type' => 'stock_in',
                'user_id' => $userId, 'occurred_at' => now(), 'synced_at' => now(),
            ]);

            AuditLog::query()->create([
                'actor_type' => 'user', 'actor_id' => (string) $userId, 'action' => 'stock.receive',
                'subject_type' => 'batch', 'subject_id' => $batch->id, 'occurred_at' => now(),
                'after' => ['qty_base_units' => $qty, 'pack' => $in['pack'], 'packs' => $in['qty'], 'unit_cost_ugx' => $unitCost, 'batch_no' => $in['batch_no']],
            ]);

            return $movement;
        });
        app(StorefrontStock::class)->changed($item->shop_id);

        return $movement;
    }

    public function baseUnitsPerPack(ShopProduct $item, string $pack): int
    {
        if ($pack === 'unit') {
            return 1;
        }

        $unit = $item->product === null ? null : $item->product->packUnits->firstWhere('name', $pack);
        if ($unit === null) {
            throw new DomainException(trans('plugins/rush-care::counter.stock_in.unknown_pack'));
        }

        return $unit->base_units;
    }

    /**
     * On hand per batch for this shop.
     *
     * @return Collection<string, int>
     */
    public function onHandByBatch(): Collection
    {
        return StockMovement::query()->selectRaw('batch_id, SUM(qty_base_units) AS on_hand')->groupBy('batch_id')
            ->pluck('on_hand', 'batch_id')->map(fn ($v) => (int) $v);
    }
}
