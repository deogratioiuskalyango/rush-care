<?php

namespace Botble\RushCare\Models;

use Botble\RushCare\Models\Concerns\BelongsToShop;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** History of consent given and withdrawn. `rc_customers.consent_sms_at` holds the current state. */
class Consent extends Model
{
    use BelongsToShop;
    use HasUuids;

    public $timestamps = false;

    protected $table = 'rc_consents';

    protected $guarded = [];

    protected $casts = ['granted_at' => 'datetime', 'revoked_at' => 'datetime'];
}
