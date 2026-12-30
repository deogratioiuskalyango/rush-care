<?php

namespace Botble\RushCare\Models;

use Botble\RushCare\Models\Concerns\BelongsToShop;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** @property string $paid_until Y-m-d, last day covered */
class Subscription extends Model
{
    use BelongsToShop;
    use HasUuids;

    protected $table = 'rc_subscriptions';

    protected $guarded = [];
}
