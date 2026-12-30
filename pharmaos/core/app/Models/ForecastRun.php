<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrg;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Append-only record of one forecast: input series, method, accuracy and the full AI response. */
class ForecastRun extends Model
{
    use BelongsToOrg, HasUuids;

    public const UPDATED_AT = null;

    protected $fillable = ['org_id', 'product_id', 'region', 'horizon_weeks', 'status', 'method', 'wape', 'model_version', 'input', 'result', 'requested_by'];

    protected $casts = ['input' => 'array', 'result' => 'array', 'wape' => 'float', 'created_at' => 'immutable_datetime'];
}
