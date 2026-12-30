<?php

namespace Botble\RushCare\Models;

use Botble\RushCare\Models\Concerns\BelongsToShop;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property string $kind
 * @property int $months
 * @property int $amount_ugx
 * @property string $status
 * @property string $provider
 * @property string|null $provider_ref
 */
class Invoice extends Model
{
    use BelongsToShop;
    use HasUuids;

    protected $table = 'rc_invoices';

    protected $guarded = [];

    protected $casts = ['paid_at' => 'datetime', 'amount_ugx' => 'integer', 'months' => 'integer'];
}
