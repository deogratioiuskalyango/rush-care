<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use App\Models\Concerns\BelongsToOrg;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class Pack extends Model
{
    use Audited, BelongsToOrg, HasUuids;

    protected $casts = ['units_per_pack' => 'integer'];

    protected $fillable = ['org_id', 'product_id', 'gtin', 'description', 'units_per_pack', 'base_unit'];
}
