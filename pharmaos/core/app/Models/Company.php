<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use App\Models\Concerns\BelongsToOrg;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class Company extends Model
{
    use Audited, BelongsToOrg, HasUuids;

    protected $fillable = ['org_id', 'legal_name', 'registration_no', 'country'];
}
