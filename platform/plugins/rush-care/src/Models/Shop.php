<?php

namespace Botble\RushCare\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property string|null $org_id
 * @property string $name
 * @property string $outlet_type
 * @property string|null $nda_licence_no
 * @property string|null $district
 * @property string $timezone
 */
class Shop extends Model
{
    use HasUuids;

    public const DRUG_SHOP = 'drug_shop';

    public const RETAIL_PHARMACY = 'retail_pharmacy';

    protected $table = 'rc_shops';

    protected $fillable = ['org_id', 'name', 'outlet_type', 'nda_licence_no', 'district', 'closing_time', 'timezone', 'summary_phone', 'referral_code', 'referred_by_shop_id'];
}
