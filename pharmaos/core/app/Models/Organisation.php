<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class Organisation extends Model
{
    use HasUuids;

    public const TYPES = ['self', 'manufacturer', 'supplier', 'buyer', 'logistics', 'lab'];

    protected $fillable = ['name', 'type', 'country', 'tax_id', 'is_demo'];

    protected $casts = ['is_demo' => 'boolean'];
}
