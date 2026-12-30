<?php

namespace Botble\RushCare\Models;

use Botble\RushCare\Models\Concerns\BelongsToShop;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A credit customer. Created on the counter phone (client UUID). Name and phone only.
 *
 * @property string $id
 * @property string $shop_id
 * @property string $name
 * @property string|null $phone
 * @property Carbon|null $consent_sms_at
 */
class Customer extends Model
{
    use BelongsToShop;
    use HasUuids;

    protected $table = 'rc_customers';

    protected $fillable = ['id', 'shop_id', 'name', 'phone'];

    protected $casts = ['consent_sms_at' => 'datetime'];
}
