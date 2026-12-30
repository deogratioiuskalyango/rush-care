<?php

namespace Botble\RushCare\Services;

use Botble\RushCare\Domain\DrugClassPolicy;
use Botble\RushCare\Models\AuditLog;
use Botble\RushCare\Models\Product;
use Botble\RushCare\Models\ShopProduct;
use DomainException;
use Illuminate\Support\Facades\DB;

/** What a shop sells and at what price. Every price change leaves an audit row. */
class ShopCatalogService
{
    public function __construct(private StockService $stock) {}

    /**
     * Add a master-list product to this shop.
     *
     * @param  array<string, int>  $packPrices
     *
     * @throws DomainException with a sentence for the user
     */
    public function addMaster(Product $product, int $price, array $packPrices, int $reorder, int $userId): ShopProduct
    {
        $reason = DrugClassPolicy::blockReason($this->stock->shop()->outlet_type, $product->drug_class);
        if ($reason !== null) {
            throw new DomainException(trans('plugins/rush-care::counter.reasons.'.$reason, ['class' => $product->drug_class]));
        }
        if (ShopProduct::query()->where('product_id', $product->id)->exists()) {
            throw new DomainException(trans('plugins/rush-care::counter.products.already', ['name' => $product->name]));
        }

        return $this->create(['product_id' => $product->id], $price, $this->onlyKnownPacks($product, $packPrices), $reorder, $userId);
    }

    /**
     * Add a shop-only item. Shop-only items are treated as non-medicines, so a name that is on
     * the master list is refused: the shop must use the master entry and its class.
     *
     * @throws DomainException with a sentence for the user
     */
    public function addLocal(string $name, int $price, int $reorder, int $userId): ShopProduct
    {
        $name = trim((string) preg_replace('/\s+/', ' ', $name));
        if (Product::query()->where('name', $name)->orWhere('generic_name', $name)->exists()) {
            throw new DomainException(trans('plugins/rush-care::counter.products.on_master', ['name' => $name]));
        }
        if (ShopProduct::query()->where('local_name', $name)->exists()) {
            throw new DomainException(trans('plugins/rush-care::counter.products.already', ['name' => $name]));
        }

        return $this->create(['local_name' => $name], $price, [], $reorder, $userId);
    }

    /** @param  array<string, int>  $packPrices */
    public function update(ShopProduct $item, int $price, array $packPrices, int $reorder, bool $active, int $userId): void
    {
        $packPrices = $item->product === null ? [] : $this->onlyKnownPacks($item->product, $packPrices);
        $before = ['price_ugx' => $item->price_per_base_unit_ugx, 'pack_prices' => $item->pack_prices ?? [], 'reorder_level' => $item->reorder_level, 'active' => $item->active];
        $after = ['price_ugx' => $price, 'pack_prices' => $packPrices, 'reorder_level' => $reorder, 'active' => $active];
        if ($before === $after) {
            return;
        }

        DB::transaction(function () use ($item, $before, $after, $userId): void {
            $item->forceFill(['price_per_base_unit_ugx' => $after['price_ugx'], 'pack_prices' => $after['pack_prices'] ?: null,
                'reorder_level' => $after['reorder_level'], 'active' => $after['active']])->save();
            $this->audit('price.change', $item, $userId, ['before' => $before, 'after' => $after]);
        });
    }

    /**
     * @param  array{product_id?: string, local_name?: string}  $who
     * @param  array<string, int>  $packPrices
     */
    private function create(array $who, int $price, array $packPrices, int $reorder, int $userId): ShopProduct
    {
        return DB::transaction(function () use ($who, $price, $packPrices, $reorder, $userId): ShopProduct {
            $item = ShopProduct::query()->create($who + [
                'price_per_base_unit_ugx' => $price, 'pack_prices' => $packPrices ?: null, 'reorder_level' => $reorder,
            ]);
            $this->audit('product.add', $item, $userId, ['price_ugx' => $price, 'pack_prices' => $packPrices, 'reorder_level' => $reorder] + $who);

            return $item;
        });
    }

    /**
     * Drop prices for packs the product doesn't have, and zero prices (blank = sell by unit only).
     *
     * @param  array<string, int>  $packPrices
     * @return array<string, int>
     */
    private function onlyKnownPacks(Product $product, array $packPrices): array
    {
        $names = $product->packUnits()->pluck('name')->all();

        return array_filter($packPrices, fn ($p, $name) => in_array($name, $names, true) && $p > 0, ARRAY_FILTER_USE_BOTH);
    }

    /** @param  array<string, mixed>  $after */
    private function audit(string $action, ShopProduct $item, int $userId, array $after): void
    {
        AuditLog::query()->create([
            'actor_type' => 'user', 'actor_id' => (string) $userId, 'action' => $action,
            'subject_type' => 'shop_product', 'subject_id' => $item->id, 'occurred_at' => now('UTC'), 'after' => $after,
        ]);
    }
}
