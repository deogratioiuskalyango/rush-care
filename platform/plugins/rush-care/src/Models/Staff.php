<?php

namespace Botble\RushCare\Models;

use Botble\RushCare\Models\Concerns\BelongsToShop;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Someone who sells on a paired counter phone and signs in there with a PIN (no account).
 *
 * @property string $id
 * @property string $shop_id
 * @property string $name
 * @property string $role
 * @property string $pin_hash
 * @property string $pin_salt
 * @property int $pin_iterations
 * @property int $discount_limit_ugx
 * @property bool $active
 */
class Staff extends Model
{
    use BelongsToShop;
    use HasUuids;

    protected $table = 'rc_staff';

    protected $fillable = ['shop_id', 'name', 'role', 'discount_limit_ugx', 'active'];

    protected $hidden = ['pin_hash', 'pin_salt'];

    protected $casts = ['pin_iterations' => 'integer', 'discount_limit_ugx' => 'integer', 'active' => 'boolean'];
}
