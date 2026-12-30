<?php

namespace Botble\RushCare\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Rider extends Model
{
    use HasUuids;

    protected $table = 'rc_riders';

    protected $fillable = ['name', 'phone', 'active'];

    protected $hidden = ['token_hash'];

    protected $casts = ['active' => 'boolean'];

    public function deliveries(): HasMany
    {
        return $this->hasMany(Delivery::class, 'rider_id');
    }

    /** Issues a new private link token; only its hash is stored. Returns the plain token once. */
    public function issueToken(): string
    {
        $token = Str::random(40);
        $this->forceFill(['token_hash' => hash('sha256', $token)])->save();

        return $token;
    }

    public static function findByToken(string $token): ?self
    {
        if (strlen($token) !== 40) {
            return null;
        }

        return static::query()->where('active', true)->where('token_hash', hash('sha256', $token))->first();
    }
}
