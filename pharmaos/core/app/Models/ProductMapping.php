<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use App\Models\Concerns\BelongsToOrg;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class ProductMapping extends Model
{
    use Audited, BelongsToOrg, HasUuids;

    protected $fillable = ['org_id', 'source_id', 'external_code', 'product_id', 'confirmed_by'];
}
