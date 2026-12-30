<?php

namespace Botble\RushCare\Models;

use Botble\RushCare\Models\Concerns\BelongsToShop;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A website product sold from a shop product: one website item = base_units_per_item base units.
 *
 * @property string $id
 * @property string $shop_id
 * @property int $ec_product_id
 * @property string $shop_product_id
 * @property int $base_units_per_item
 * @property ShopProduct $shopProduct
 */
class StorefrontLink extends Model
{
    use BelongsToShop;
    use HasUuids;

    protected $table = 'rc_storefront_links';

    protected $fillable = ['shop_id', 'ec_product_id', 'shop_product_id', 'base_units_per_item'];

    protected $casts = ['ec_product_id' => 'integer', 'base_units_per_item' => 'integer'];

    /** @return BelongsTo<ShopProduct, $this> */
    public function shopProduct(): BelongsTo
    {
        return $this->belongsTo(ShopProduct::class);
    }
}
