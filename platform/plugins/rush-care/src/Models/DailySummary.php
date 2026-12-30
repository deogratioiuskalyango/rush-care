<?php

namespace Botble\RushCare\Models;

use Botble\RushCare\Models\Concerns\BelongsToShop;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** One evening summary per shop per business day: what was built and whether it went. */
class DailySummary extends Model
{
    use BelongsToShop;
    use HasUuids;

    protected $table = 'rc_daily_summaries';

    protected $guarded = [];

    protected $casts = ['payload' => 'array', 'sent_at' => 'datetime', 'business_date' => 'date:Y-m-d'];
}
