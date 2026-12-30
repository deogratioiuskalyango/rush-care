<?php

namespace Botble\RushCare\Models;

use Botble\RushCare\Models\Concerns\AppendOnly;
use Botble\RushCare\Models\Concerns\BelongsToShop;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class AuditLog extends Model
{
    use AppendOnly;
    use BelongsToShop;
    use HasUuids;

    public $timestamps = false;

    protected $table = 'rc_audit_log';

    protected $fillable = ['shop_id', 'actor_type', 'actor_id', 'action', 'subject_type', 'subject_id', 'after', 'occurred_at'];

    protected $casts = ['after' => 'array', 'occurred_at' => 'datetime'];
}
