<?php

namespace App\Models;

use App\Domain\Products\ClinicalReview;
use App\Models\Concerns\Audited;
use App\Models\Concerns\BelongsToOrg;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Product extends Model
{
    use Audited, BelongsToOrg, HasUuids;

    public const STATUSES = ['idea', 'development', 'registered', 'marketed', 'discontinued'];

    /** New records always start unreviewed; only ProductMaster::review() changes this. */
    protected $attributes = ['clinical_review_status' => ClinicalReview::NEEDS_REVIEW];

    protected $fillable = ['org_id', 'code', 'generic_name', 'brand_name', 'dosage_form', 'strength_text', 'route',
        'therapeutic_class', 'status', 'clinical_review_status', 'is_demo'];

    protected $casts = ['is_demo' => 'boolean'];

    public function components(): HasMany
    {
        return $this->hasMany(ProductComponent::class);
    }

    public function packs(): HasMany
    {
        return $this->hasMany(Pack::class);
    }

    /** @return HasMany<Registration, $this> */
    public function registrations(): HasMany
    {
        return $this->hasMany(Registration::class);
    }
}
