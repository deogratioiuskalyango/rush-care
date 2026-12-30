<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrg;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Append-only: "read and understood", backed by an e-signature. */
class TrainingRecord extends Model
{
    use BelongsToOrg, HasUuids;

    public $timestamps = false;

    protected $fillable = ['org_id', 'document_version_id', 'user_id', 'signature_id', 'acknowledged_at'];

    protected $casts = ['acknowledged_at' => 'immutable_datetime'];
}
