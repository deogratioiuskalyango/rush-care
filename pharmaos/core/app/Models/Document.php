<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use App\Models\Concerns\BelongsToOrg;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Document extends Model
{
    use Audited, BelongsToOrg, HasUuids;

    public const TYPES = ['SOP', 'spec', 'MBR', 'protocol', 'report', 'policy', 'dossier'];

    protected $fillable = ['org_id', 'number', 'title', 'type', 'owner_id'];

    /** @return HasMany<DocumentVersion, $this> */
    public function versions(): HasMany
    {
        return $this->hasMany(DocumentVersion::class)->orderBy('version');
    }

    public function effectiveVersion(): HasOne
    {
        return $this->hasOne(DocumentVersion::class)->where('status', 'effective');
    }
}
