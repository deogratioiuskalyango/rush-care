<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrg;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Append-only. Corrections are a new signature (e.g. "rejected"), never an edit. */
class ESignature extends Model
{
    use BelongsToOrg, HasUuids;

    public $timestamps = false;

    protected $table = 'e_signatures';

    protected $fillable = ['org_id', 'entity_type', 'entity_id', 'record_hash', 'meaning', 'user_id', 'signer_name', 'signed_at', 'comment', 'auth_method'];

    protected $casts = ['signed_at' => 'immutable_datetime'];
}
