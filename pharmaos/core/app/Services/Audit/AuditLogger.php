<?php

namespace App\Services\Audit;

use App\Domain\Audit\AuditChain;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Writes hash-chained audit events. One stream per (entity_type, entity_id); an advisory lock
 * serialises writers on the same stream so the chain can't fork.
 */
class AuditLogger
{
    private ?string $reason = null;

    public function __construct(private TenantContext $context) {}

    /** Attach a reason to every audit event written inside $fn (GMP: why a record changed). */
    public function withReason(string $reason, callable $fn): mixed
    {
        $prev = $this->reason;
        $this->reason = $reason;
        try {
            return $fn();
        } finally {
            $this->reason = $prev;
        }
    }

    /**
     * @param  string|null  $orgId  defaults to the tenant context; system writes pass the record's org
     * @param  string|null  $connection  the connection the audited change was written on (system writes use the owner)
     */
    public function record(string $entityType, string $entityId, string $action, ?array $before, ?array $after,
        ?string $reason = null, ?string $orgId = null, ?string $connection = null): string
    {
        $orgId ??= $this->context->orgId() ?? throw new \LogicException('Audit event without an organisation');
        $db = DB::connection($connection);

        return $db->transaction(function () use ($db, $orgId, $entityType, $entityId, $action, $before, $after, $reason) {
            $db->select('select pg_advisory_xact_lock(hashtextextended(?, 0))', ["{$entityType}:{$entityId}"]);
            $prev = $db->table('audit_events')->where('entity_type', $entityType)->where('entity_id', $entityId)
                ->orderByDesc('seq')->value('hash') ?? AuditChain::GENESIS;

            $event = [
                'id' => (string) Str::uuid7(),
                'org_id' => $orgId,
                'entity_type' => $entityType,
                'entity_id' => $entityId,
                'action' => $action,
                'before' => $before,
                'after' => $after,
                'reason' => $reason ?? $this->reason,
                'user_id' => $this->context->userId(),
                'at' => CarbonImmutable::now('UTC')->format('Y-m-d\TH:i:s.u\Z'),
            ];
            $hash = AuditChain::hash($prev, $event);
            $db->table('audit_events')->insert(array_merge($event, [
                'before' => $before === null ? null : json_encode($before),
                'after' => $after === null ? null : json_encode($after),
                'prev_hash' => $prev,
                'hash' => $hash,
            ]));

            return $hash;
        });
    }

    /** @return list<array<string, mixed>> the stream, oldest first, in the shape AuditChain hashes */
    public function stream(string $entityType, string $entityId): array
    {
        return DB::table('audit_events')->where('entity_type', $entityType)->where('entity_id', $entityId)
            ->orderBy('seq')->get()->map(fn ($r) => [
                ...(array) $r,
                'before' => $r->before === null ? null : json_decode($r->before, true),
                'after' => $r->after === null ? null : json_decode($r->after, true),
                'at' => CarbonImmutable::parse($r->at)->utc()->format('Y-m-d\TH:i:s.u\Z'),
            ])->all();
    }

    /** @return array{valid: bool, events: int, broken_at: int|null} */
    public function verify(string $entityType, string $entityId): array
    {
        $events = $this->stream($entityType, $entityId);
        $break = AuditChain::firstBreak($events);

        return ['valid' => $break === null, 'events' => count($events), 'broken_at' => $break];
    }
}
