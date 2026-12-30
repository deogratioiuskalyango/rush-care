<?php

namespace Botble\RushCare\Models;

use Botble\RushCare\Models\Concerns\AppendOnly;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class DeliveryEvent extends Model
{
    use AppendOnly;
    use HasUuids;

    public $timestamps = false;

    protected $table = 'rc_delivery_events';

    protected $fillable = ['delivery_id', 'status', 'note', 'actor_type', 'actor_id', 'occurred_at'];

    protected $casts = ['occurred_at' => 'datetime'];
}
