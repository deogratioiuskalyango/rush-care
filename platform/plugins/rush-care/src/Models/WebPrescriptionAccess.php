<?php

namespace Botble\RushCare\Models;

use Botble\RushCare\Models\Concerns\AppendOnly;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Who uploaded, opened, reviewed or linked a web prescription, and when. Rows are never changed. */
class WebPrescriptionAccess extends Model
{
    use AppendOnly;
    use HasUuids;

    public $timestamps = false;

    protected $table = 'rc_web_prescription_access';

    protected $fillable = ['web_prescription_id', 'user_id', 'action', 'occurred_at'];

    protected $casts = ['occurred_at' => 'datetime'];
}
