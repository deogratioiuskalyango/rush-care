<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use App\Models\Concerns\BelongsToOrg;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class Registration extends Model
{
    use Audited, BelongsToOrg, HasUuids;

    protected $casts = ['submitted_on' => 'date:Y-m-d', 'granted_on' => 'date:Y-m-d', 'expires_on' => 'date:Y-m-d'];

    public function isSellable(): bool
    {
        return \App\Domain\Products\Registration::isSellable($this->status, $this->expires_on?->toDateTimeImmutable(), CarbonImmutable::today());
    }

    protected $fillable = ['org_id', 'product_id', 'country', 'authority', 'number', 'status', 'holder_name', 'submitted_on', 'granted_on', 'expires_on', 'document_id'];
}
