<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use App\Models\Concerns\BelongsToOrg;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class Facility extends Model
{
    use Audited, BelongsToOrg, HasUuids;

    public const KINDS = ['office', 'plant', 'warehouse', 'lab'];

    protected $fillable = ['org_id', 'company_id', 'name', 'kind', 'address', 'is_gmp', 'is_demo'];

    protected $casts = ['is_gmp' => 'boolean', 'is_demo' => 'boolean'];
}
