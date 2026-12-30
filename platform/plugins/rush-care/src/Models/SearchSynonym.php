<?php

namespace Botble\RushCare\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Brand name → generic name for website search. Shared by all shops, like the master list.
 * Only rows with reviewed_at set are used.
 *
 * @property string $id
 * @property string $term
 * @property string $generic
 * @property int|null $reviewed_by
 * @property Carbon|null $reviewed_at
 */
class SearchSynonym extends Model
{
    use HasUuids;

    protected $table = 'rc_search_synonyms';

    protected $fillable = ['term', 'generic', 'reviewed_by', 'reviewed_at'];

    protected $casts = ['reviewed_at' => 'datetime'];
}
