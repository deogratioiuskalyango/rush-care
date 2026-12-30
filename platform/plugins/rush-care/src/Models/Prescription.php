<?php

namespace Botble\RushCare\Models;

use Botble\RushCare\Models\Concerns\BelongsToShop;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A prescription captured for a Class A or B1 sale in a pharmacy. Health data: names are encrypted
 * at rest, only owners and pharmacists may see it, and every view writes an audit row.
 *
 * @property string $id
 * @property string $sale_id
 * @property string $prescriber_name
 * @property string|null $prescriber_facility
 * @property string $patient_name
 * @property Carbon $issued_on
 * @property string|null $photo_path
 */
class Prescription extends Model
{
    use BelongsToShop;
    use HasUuids;

    protected $table = 'rc_prescriptions';

    protected $guarded = [];

    protected $hidden = ['prescriber_name', 'prescriber_facility', 'patient_name', 'photo_path'];

    protected $casts = [
        'prescriber_name' => 'encrypted', 'prescriber_facility' => 'encrypted', 'patient_name' => 'encrypted',
        'issued_on' => 'date',
    ];
}
