<?php

namespace App\Domain\Audit;

use App\Domain\Support\CanonicalJson;

/**
 * Hash chain per audited record: hash = sha256(prev_hash + "\n" + canonical(event)).
 * Editing, inserting or removing an event in the middle of a stream breaks every later hash.
 */
final class AuditChain
{
    public const GENESIS = '0000000000000000000000000000000000000000000000000000000000000000';

    /** The fields that are hashed. Anything else on the row is not covered. */
    public const FIELDS = ['id', 'org_id', 'entity_type', 'entity_id', 'action', 'before', 'after', 'reason', 'user_id', 'at'];

    /** @param array<string, mixed> $event */
    public static function hash(string $prevHash, array $event): string
    {
        return hash('sha256', $prevHash."\n".CanonicalJson::encode(array_intersect_key($event, array_flip(self::FIELDS))));
    }

    /**
     * @param  iterable<array<string, mixed>>  $events  one stream, oldest first, each with prev_hash and hash
     * @return int|null position of the first event that doesn't verify, or null if the stream is intact
     */
    public static function firstBreak(iterable $events): ?int
    {
        $expectedPrev = self::GENESIS;
        foreach (array_values(is_array($events) ? $events : iterator_to_array($events)) as $i => $e) {
            if ($e['prev_hash'] !== $expectedPrev || $e['hash'] !== self::hash($e['prev_hash'], $e)) {
                return $i;
            }
            $expectedPrev = $e['hash'];
        }

        return null;
    }
}
