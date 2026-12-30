<?php

namespace Botble\RushCare\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $product_id
 * @property string $name
 * @property int $base_units
 */
class PackUnit extends Model
{
    use HasUuids;

    protected $table = 'rc_pack_units';

    protected $fillable = ['product_id', 'name', 'base_units'];

    protected $casts = ['base_units' => 'integer'];
}
