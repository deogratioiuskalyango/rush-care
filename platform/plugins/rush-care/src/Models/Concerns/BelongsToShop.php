<?php

namespace Botble\RushCare\Models\Concerns;

use Botble\RushCare\Support\ShopContext;
use Illuminate\Database\Eloquent\Builder;
use LogicException;

/**
 * Shop isolation for MySQL (stands in for row-level security).
 * No shop in context = no rows (fails closed). New rows take the context's shop
 * and refuse any other.
 */
trait BelongsToShop
{
    public static function bootBelongsToShop(): void
    {
        static::addGlobalScope('shop', function (Builder $query): void {
            $context = app(ShopContext::class);
            if ($context->isSystem()) {
                return;
            }

            $shopId = $context->shopId();
            $column = $query->getModel()->getTable().'.shop_id';
            $shopId === null ? $query->whereRaw('1 = 0') : $query->where($column, $shopId);
        });

        static::creating(function ($model): void {
            $context = app(ShopContext::class);
            if ($context->isSystem() && $model->shop_id) {
                return;
            }

            $shopId = $context->requireShopId();
            if ($model->shop_id && $model->shop_id !== $shopId) {
                throw new LogicException('Cannot create a row for another shop.');
            }

            $model->shop_id = $shopId;
        });
    }
}
