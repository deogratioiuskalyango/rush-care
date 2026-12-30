<?php

namespace Botble\RushCare\Models;

use Botble\RushCare\Models\Concerns\BelongsToShop;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A product this shop sells, with its prices.
 *
 * @property string $id
 * @property string $shop_id
 * @property string|null $product_id
 * @property string|null $local_name
 * @property string|null $barcode
 * @property int $price_per_base_unit_ugx
 * @property array<string, int>|null $pack_prices
 * @property int $reorder_level
 * @property bool $active
 * @property Product|null $product
 */
class ShopProduct extends Model
{
    use BelongsToShop;
    use HasUuids;

    protected $table = 'rc_shop_products';

    protected $fillable = ['shop_id', 'product_id', 'local_name', 'barcode', 'price_per_base_unit_ugx', 'pack_prices', 'reorder_level', 'active'];

    protected $casts = [
        'price_per_base_unit_ugx' => 'integer', 'pack_prices' => 'array', 'reorder_level' => 'integer', 'active' => 'boolean',
    ];

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** @return HasMany<Batch, $this> */
    public function batches(): HasMany
    {
        return $this->hasMany(Batch::class);
    }

    public function displayName(): string
    {
        return $this->product !== null ? $this->product->name : (string) $this->local_name;
    }

    /** Shop-only items have no master row; they are non-medicines. */
    public function drugClass(): string
    {
        return $this->product !== null ? $this->product->drug_class : 'NON_MEDICINE';
    }
}
