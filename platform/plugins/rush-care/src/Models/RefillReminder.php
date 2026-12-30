<?php

namespace Botble\RushCare\Models;

use Botble\RushCare\Models\Concerns\BelongsToShop;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $shop_id
 * @property int $ec_order_id
 * @property string $phone
 * @property CarbonImmutable $remind_on
 * @property string $token
 * @property Carbon|null $sent_at
 * @property Carbon|null $stopped_at
 */
class RefillReminder extends Model
{
    use BelongsToShop;
    use HasUuids;

    protected $table = 'rc_refill_reminders';

    protected $fillable = ['shop_id', 'ec_order_id', 'phone', 'remind_on', 'consent_at', 'token', 'sent_at', 'stopped_at'];

    protected $casts = ['remind_on' => 'immutable_date', 'consent_at' => 'datetime', 'sent_at' => 'datetime', 'stopped_at' => 'datetime', 'ec_order_id' => 'integer'];
}
