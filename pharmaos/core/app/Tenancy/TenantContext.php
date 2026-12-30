<?php

namespace App\Tenancy;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Which organisation (and user) the current database session acts for.
 *
 * Sets PostgreSQL settings read by the RLS policies, so isolation holds even if a query
 * forgets a where-clause. Registered as a singleton.
 */
final class TenantContext
{
    public const SYSTEM_CONNECTION = 'pgsql_owner';

    private ?string $orgId = null;

    private ?string $userId = null;

    /** @var list<string> */
    private array $roles = [];

    public function set(string $orgId, ?string $userId = null): void
    {
        foreach ([$orgId, $userId] as $id) {
            if ($id !== null && ! Str::isUuid($id)) {
                throw new InvalidArgumentException('Tenant context ids must be UUIDs');
            }
        }
        DB::select("select set_config('app.org_id', ?, false), set_config('app.user_id', ?, false)", [$orgId, $userId ?? '']);
        $this->orgId = $orgId;
        $this->userId = $userId;
    }

    public function clear(): void
    {
        DB::select("select set_config('app.org_id', '', false), set_config('app.user_id', '', false)");
        $this->orgId = null;
        $this->userId = null;
        $this->roles = [];
    }

    /** @param list<string> $roles */
    public function setRoles(array $roles): void
    {
        $this->roles = array_values(array_unique($roles));
    }

    /** @return list<string> */
    public function roles(): array
    {
        return $this->roles;
    }

    public function orgId(): ?string
    {
        return $this->orgId;
    }

    public function userId(): ?string
    {
        return $this->userId;
    }

    /** Run $fn as $orgId, then restore whatever context was there before. */
    public function run(string $orgId, callable $fn, ?string $userId = null): mixed
    {
        [$prevOrg, $prevUser] = [$this->orgId, $this->userId];
        $this->set($orgId, $userId);
        try {
            return $fn();
        } finally {
            $prevOrg === null ? $this->clear() : $this->set($prevOrg, $prevUser);
        }
    }

    /**
     * Cross-organisation work (onboarding a new org, scheduled jobs). The callback gets the name of
     * the owner connection, which RLS does not apply to; use it explicitly: Model::on($connection).
     */
    public static function system(callable $fn): mixed
    {
        return $fn(self::SYSTEM_CONNECTION);
    }
}
