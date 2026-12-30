<?php

namespace Botble\RushCare\Models;

use Botble\RushCare\Models\Concerns\AppendOnly;
use Botble\RushCare\Models\Concerns\BelongsToShop;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Stock ledger row. On hand = sum of qty_base_units per batch.
 *
 * @property string $id
 * @property string $batch_id
 * @property int $qty_base_units
 * @property string $kind
 */
class StockMovement extends Model
{
    use AppendOnly;
    use BelongsToShop;
    use HasUuids;

    public const UPDATED_AT = null;

    protected $table = 'rc_stock_movements';

    protected $fillable = [
        'id', 'shop_id', 'batch_id', 'qty_base_units', 'kind', 'ref_type', 'ref_id', 'reason_code',
        'user_id', 'staff_id', 'device_id', 'occurred_at', 'synced_at', 'flags',
    ];

    protected $casts = ['qty_base_units' => 'integer', 'occurred_at' => 'datetime', 'synced_at' => 'datetime', 'flags' => 'array'];
}
