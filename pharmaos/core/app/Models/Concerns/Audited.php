<?php

namespace App\Models\Concerns;

use App\Services\Audit\AuditLogger;

/**
 * Writes an audit event for every create, update and delete of the model.
 * Wrap writes in DB::transaction so the change and its audit event commit together.
 */
trait Audited
{
    /** Attributes never copied into the audit trail. */
    protected static array $auditExclude = ['password', 'remember_token', 'mfa_secret', 'created_at', 'updated_at'];

    public static function bootAudited(): void
    {
        static::created(fn ($m) => $m->writeAudit('created', null, $m->auditable($m->getAttributes())));
        static::updated(function ($m) {
            $changed = $m->auditable($m->getChanges());
            if ($changed !== []) {
                $m->writeAudit('updated', array_intersect_key($m->auditable($m->getOriginal()), $changed), $changed);
            }
        });
        static::deleted(fn ($m) => $m->writeAudit('deleted', $m->auditable($m->getAttributes()), null));
    }

    public function auditEntityType(): string
    {
        return $this->getTable();
    }

    protected function auditable(array $attributes): array
    {
        return array_diff_key($attributes, array_flip(static::$auditExclude));
    }

    protected function writeAudit(string $action, ?array $before, ?array $after): void
    {
        $orgId = $this->getTable() === 'organisations' ? $this->getKey() : $this->getAttribute('org_id');
        app(AuditLogger::class)->record($this->auditEntityType(), (string) $this->getKey(), $action, $before, $after,
            orgId: $orgId, connection: $this->getConnectionName());
    }
}
