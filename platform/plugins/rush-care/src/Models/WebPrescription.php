<?php

namespace Botble\RushCare\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A prescription photo sent from the website. Not tied to a shop: the website is filled by the Rush Care
 * pharmacy, and only admins with `rush-care.prescriptions` can open these.
 *
 * @property string $id
 * @property string $reference
 * @property string $name
 * @property string $phone
 * @property string|null $area
 * @property string|null $note
 * @property string $photo_path
 * @property int|null $ec_order_id
 * @property string $status
 * @property Carbon|null $reviewed_at
 * @property Carbon $created_at
 */
class WebPrescription extends Model
{
    use HasUuids;

    protected $table = 'rc_web_prescriptions';

    protected $guarded = [];

    protected $hidden = ['name', 'phone', 'note', 'photo_path', 'review_note'];

    protected $casts = [
        'name' => 'encrypted', 'phone' => 'encrypted', 'note' => 'encrypted', 'review_note' => 'encrypted',
        'reviewed_at' => 'datetime', 'consent_at' => 'datetime',
    ];

    /** @return HasMany<WebPrescriptionAccess, $this> */
    public function access(): HasMany
    {
        return $this->hasMany(WebPrescriptionAccess::class, 'web_prescription_id')->orderBy('occurred_at');
    }
}
