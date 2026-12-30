<?php

namespace Botble\RushCare\Models;

use Botble\RushCare\Models\Concerns\AppendOnly;
use Botble\RushCare\Models\Concerns\BelongsToShop;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A voided sale. Append-only: the sale row stays as it was; this row and reversing movements undo it.
 *
 * @property string $id
 * @property string $sale_id
 * @property int $user_id
 * @property string $reason
 */
class SaleVoid extends Model
{
    use AppendOnly;
    use BelongsToShop;
    use HasUuids;

    public $timestamps = false;

    protected $table = 'rc_sale_voids';

    protected $guarded = [];

    protected $casts = ['user_id' => 'integer', 'occurred_at' => 'datetime'];
}
