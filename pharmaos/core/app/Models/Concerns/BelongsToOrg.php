<?php

namespace App\Models\Concerns;

use App\Models\Organisation;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Fills org_id from the tenant context. RLS does the actual isolation; this only saves typing
 * and fails early when there is no context.
 */
trait BelongsToOrg
{
    public static function bootBelongsToOrg(): void
    {
        static::creating(function ($model) {
            if (empty($model->org_id)) {
                $model->org_id = app(TenantContext::class)->orgId()
                    ?? throw new \LogicException(static::class.' created without an organisation context');
            }
        });
    }

    public function organisation(): BelongsTo
    {
        return $this->belongsTo(Organisation::class, 'org_id');
    }
}
