<?php

namespace Botble\RushCare\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Who may work in a shop. Not shop-scoped: it is how the scope gets its shop.
 *
 * @property string $shop_id
 * @property int $user_id
 * @property string $role
 */
class Membership extends Model
{
    use HasUuids;

    protected $table = 'rc_memberships';

    protected $fillable = ['user_id', 'shop_id', 'role'];

    protected $casts = ['user_id' => 'integer'];
}
