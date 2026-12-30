<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use App\Models\Concerns\BelongsToOrg;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class DemandSource extends Model
{
    use Audited, BelongsToOrg, HasUuids;

    public const KINDS = ['rushcare_shop', 'partner_pharmacy', 'wholesaler', 'institution', 'tender', 'public_dataset'];

    protected $fillable = ['org_id', 'name', 'kind', 'region', 'consent_document_id', 'consent_expires_on', 'status', 'is_demo'];

    protected $hidden = ['key_hash'];

    protected $casts = ['consent_expires_on' => 'date:Y-m-d', 'last_received_at' => 'datetime', 'key_issued_at' => 'datetime', 'is_demo' => 'boolean'];

    /** No consent on file, or it has run out: no data is accepted or used. */
    public function hasValidConsent(): bool
    {
        return $this->consent_document_id !== null
            && ($this->consent_expires_on === null || $this->consent_expires_on->endOfDay()->isFuture());
    }
}
