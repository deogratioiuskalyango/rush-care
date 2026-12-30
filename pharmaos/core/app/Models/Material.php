<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use App\Models\Concerns\BelongsToOrg;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class Material extends Model
{
    use Audited, BelongsToOrg, HasUuids;

    protected $fillable = ['org_id', 'code', 'name', 'kind', 'substance_id', 'uom', 'shelf_life_months', 'storage_condition', 'is_demo'];
}
