<?php

namespace Botble\RushCare\Models;

use Botble\RushCare\Models\Concerns\BelongsToShop;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $id
 * @property string $shop_id
 * @property string $shop_product_id
 * @property string $batch_no
 * @property CarbonImmutable $expiry_date
 * @property int $unit_cost_ugx
 * @property string|null $supplier_id
 * @property string|null $blocked_reason
 * @property ShopProduct $shopProduct
 */
class Batch extends Model
{
    use BelongsToShop;
    use HasUuids;

    protected $table = 'rc_batches';

    protected $fillable = ['shop_id', 'shop_product_id', 'batch_no', 'expiry_date', 'unit_cost_ugx', 'supplier_id', 'blocked_reason', 'recall_id'];

    protected $casts = ['expiry_date' => 'immutable_date', 'unit_cost_ugx' => 'integer'];

    /** @return BelongsTo<ShopProduct, $this> */
    public function shopProduct(): BelongsTo
    {
        return $this->belongsTo(ShopProduct::class);
    }
}
