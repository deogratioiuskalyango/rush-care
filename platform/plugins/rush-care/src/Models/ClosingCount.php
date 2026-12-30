<?php

namespace Botble\RushCare\Models;

use Botble\RushCare\Models\Concerns\AppendOnly;
use Botble\RushCare\Models\Concerns\BelongsToShop;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** A closing cash count. Append-only: a recount is a new row, the latest counts. */
class ClosingCount extends Model
{
    use AppendOnly;
    use BelongsToShop;
    use HasUuids;

    public $timestamps = false;

    protected $table = 'rc_cash_counts';

    protected $guarded = [];

    protected $casts = ['occurred_at' => 'datetime', 'business_date' => 'date:Y-m-d'];
}
