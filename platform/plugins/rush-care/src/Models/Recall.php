<?php

namespace Botble\RushCare\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An NDA recall. Not shop-scoped: Rush Care admins enter it once and it blocks the batches in every shop.
 *
 * @property string $id
 * @property string $product_id
 * @property list<string> $batch_nos
 * @property string $source_url
 */
class Recall extends Model
{
    use HasUuids;

    protected $table = 'rc_recalls';

    protected $guarded = [];

    protected $casts = ['batch_nos' => 'array', 'issued_on' => 'date'];

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
