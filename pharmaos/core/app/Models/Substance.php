<?php

namespace App\Models;

use App\Domain\Products\ClinicalReview;
use App\Models\Concerns\Audited;
use App\Models\Concerns\BelongsToOrg;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class Substance extends Model
{
    use Audited, BelongsToOrg, HasUuids;

    /** New records always start unreviewed; only ProductMaster::review() changes this. */
    protected $attributes = ['clinical_review_status' => ClinicalReview::NEEDS_REVIEW];

    protected $fillable = ['org_id', 'inn_name', 'role', 'cas_no', 'pharmacopoeia', 'notes', 'clinical_review_status'];
}
