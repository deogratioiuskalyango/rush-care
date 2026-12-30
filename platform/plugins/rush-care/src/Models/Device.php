<?php

namespace Botble\RushCare\Models;

use Botble\RushCare\Models\Concerns\BelongsToShop;
use Illuminate\Auth\Authenticatable;
use Illuminate\Contracts\Auth\Authenticatable as AuthenticatableContract;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\HasApiTokens;

/**
 * A paired counter phone. It holds one Sanctum token (abilities sync:pull, sync:push).
 *
 * @property string $id
 * @property string $shop_id
 * @property string $label
 * @property int $registered_by
 * @property string|null $pair_code_hash
 * @property Carbon|null $pair_expires_at
 * @property Carbon|null $paired_at
 * @property Carbon|null $last_seen_at
 * @property Carbon|null $revoked_at
 */
class Device extends Model implements AuthenticatableContract
{
    use Authenticatable; // token holder for Sanctum; a device has no password and never signs in with one
    use BelongsToShop;
    use HasApiTokens;
    use HasUuids;

    protected $table = 'rc_devices';

    protected $fillable = ['shop_id', 'label', 'registered_by'];

    protected $hidden = ['pair_code_hash'];

    protected $casts = ['pair_expires_at' => 'datetime', 'paired_at' => 'datetime', 'last_seen_at' => 'datetime', 'revoked_at' => 'datetime'];
}
