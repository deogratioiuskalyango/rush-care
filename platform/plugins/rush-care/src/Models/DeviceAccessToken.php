<?php

namespace Botble\RushCare\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Sanctum's token model, with one change: loading the token's owner skips the shop scope.
 * A device token is how the shop is learned (EnsureDeviceActive sets ShopContext from it),
 * so the scope can't apply yet. Other token owners (Botble users) have no shop scope anyway.
 */
class DeviceAccessToken extends PersonalAccessToken
{
    protected $table = 'personal_access_tokens';

    /** @return MorphTo<Model, $this> */
    public function tokenable(): MorphTo
    {
        return $this->morphTo('tokenable')->withoutGlobalScope('shop');
    }
}
