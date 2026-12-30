<?php

namespace Botble\RushCare\Models;

use Botble\RushCare\Models\Concerns\AppendOnly;
use Botble\RushCare\Models\Concerns\BelongsToShop;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Append-only; rows arrive from the counter through SaleIngestService. */
class Payment extends Model
{
    use AppendOnly;
    use BelongsToShop;
    use HasUuids;

    public $timestamps = false;

    protected $table = 'rc_payments';

    protected $guarded = [];

    protected $casts = [];
}
