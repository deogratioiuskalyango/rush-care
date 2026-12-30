<?php

namespace Botble\RushCare\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class DeliveryZone extends Model
{
    use HasUuids;

    protected $table = 'rc_delivery_zones';

    protected $fillable = ['name', 'keywords', 'area', 'color', 'eta_text', 'active', 'cold_chain_ok', 'order'];

    protected $casts = ['keywords' => 'array', 'area' => 'array', 'active' => 'boolean', 'cold_chain_ok' => 'boolean', 'order' => 'integer'];
}
