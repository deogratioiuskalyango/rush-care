<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use App\Models\Concerns\BelongsToOrg;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DocumentVersion extends Model
{
    use Audited, BelongsToOrg, HasUuids;

    protected $fillable = ['org_id', 'document_id', 'version', 'status', 'change_summary', 'file_path', 'file_name',
        'file_sha256', 'file_size', 'author_id', 'ai_drafted', 'effective_from', 'review_due', 'submitted_at', 'decided_at'];

    protected $hidden = ['file_path'];

    protected $casts = [
        'ai_drafted' => 'boolean', 'effective_from' => 'date:Y-m-d', 'review_due' => 'date:Y-m-d',
        'submitted_at' => 'datetime', 'decided_at' => 'datetime', 'version' => 'integer', 'file_size' => 'integer',
    ];

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }
}
