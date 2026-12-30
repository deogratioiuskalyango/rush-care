<?php

namespace Botble\RushCare\Models;

use Botble\RushCare\Models\Concerns\AppendOnly;
use Botble\RushCare\Models\Concerns\BelongsToShop;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Money a customer paid back against credit. Append-only. */
class CreditRepayment extends Model
{
    use AppendOnly;
    use BelongsToShop;
    use HasUuids;

    public $timestamps = false;

    protected $table = 'rc_credit_repayments';

    protected $guarded = [];

    protected $casts = ['occurred_at' => 'datetime', 'business_date' => 'date:Y-m-d'];
}
