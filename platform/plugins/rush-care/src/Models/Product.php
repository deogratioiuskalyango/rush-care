<?php

namespace Botble\RushCare\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Medicine master list (curated by Rush Care admins, shared by all shops).
 *
 * @property string $id
 * @property string $name
 * @property string|null $generic_name
 * @property string|null $strength
 * @property string|null $form
 * @property string $drug_class
 * @property bool $is_antimicrobial
 * @property string $base_unit
 * @property string|null $nda_reg_no
 * @property bool $cold_chain
 * @property int|null $reviewed_by
 */
class Product extends Model
{
    use HasUuids;

    protected $table = 'rc_products';

    protected $fillable = [
        'name', 'generic_name', 'strength', 'form', 'drug_class', 'is_antimicrobial', 'base_unit', 'nda_reg_no', 'cold_chain',
        'review_note', 'reviewed_by', 'reviewed_at',
    ];

    protected $casts = ['is_antimicrobial' => 'boolean', 'cold_chain' => 'boolean', 'reviewed_at' => 'datetime'];

    /** @return HasMany<PackUnit, $this> */
    public function packUnits(): HasMany
    {
        return $this->hasMany(PackUnit::class);
    }
}
