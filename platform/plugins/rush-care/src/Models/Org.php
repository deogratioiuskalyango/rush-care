<?php

namespace Botble\RushCare\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * The business an owner runs. Not shop-scoped: memberships give access to its shops.
 *
 * @property string $id
 * @property string $name
 * @property int $owner_user_id
 */
class Org extends Model
{
    use HasUuids;

    protected $table = 'rc_orgs';

    protected $fillable = ['name', 'owner_user_id'];

    protected $casts = ['owner_user_id' => 'integer'];

    /** @return HasMany<Shop, $this> */
    public function shops(): HasMany
    {
        return $this->hasMany(Shop::class);
    }
}
