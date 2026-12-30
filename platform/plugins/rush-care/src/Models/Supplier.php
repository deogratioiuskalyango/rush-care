<?php

namespace Botble\RushCare\Models;

use Botble\RushCare\Models\Concerns\BelongsToShop;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property string $name
 */
class Supplier extends Model
{
    use BelongsToShop;
    use HasUuids;

    protected $table = 'rc_suppliers';

    protected $fillable = ['shop_id', 'name', 'phone'];
}
