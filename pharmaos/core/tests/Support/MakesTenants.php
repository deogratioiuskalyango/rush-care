<?php

namespace Tests\Support;

use App\Models\Membership;
use App\Models\MembershipRole;
use App\Models\Organisation;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

trait MakesTenants
{
    protected function makeOrg(string $name = 'Org', string $type = 'self'): Organisation
    {
        return Organisation::on('pgsql_owner')->create(['name' => $name.' '.Str::random(4), 'type' => $type, 'country' => 'UG']);
    }

    /** @param list<string> $roles */
    protected function makeMember(Organisation $org, array $roles, array $user = [], array $membership = []): User
    {
        $u = User::on('pgsql_owner')->create(array_merge([
            'name' => 'Test User', 'email' => Str::random(8).'@example.test', 'password' => 'secret-password',
        ], $user));
        $m = Membership::on('pgsql_owner')->create(array_merge(['org_id' => $org->id, 'user_id' => $u->id, 'status' => 'active'], $membership));
        foreach ($roles as $role) {
            MembershipRole::on('pgsql_owner')->create(['org_id' => $org->id, 'membership_id' => $m->id, 'role' => $role]);
        }

        return User::find($u->id);
    }

    /** Authenticate and send X-Org-Id on the following requests. */
    protected function actingInOrg(User $user, Organisation $org): static
    {
        Sanctum::actingAs($user);

        return $this->withHeader('X-Org-Id', $org->id);
    }

    /**
     * The RLS contract for one tenant table: rows of org A and org B exist; as A you see and change
     * only A's, can't write a row for B, can't move a row to B; with no context you see nothing.
     *
     * @param  callable(Organisation): array  $row  column values for a row of the given org (without id/org_id)
     */
    protected function assertTenantIsolated(string $table, callable $row, bool $appendOnly = false): void
    {
        $a = $this->makeOrg('A');
        $b = $this->makeOrg('B');
        $owner = DB::connection('pgsql_owner');
        $idA = (string) Str::uuid7();
        $idB = (string) Str::uuid7();
        $owner->table($table)->insert(array_merge($row($a), ['id' => $idA, 'org_id' => $a->id]));
        $owner->table($table)->insert(array_merge($row($b), ['id' => $idB, 'org_id' => $b->id]));

        $this->assertSame(0, DB::table($table)->whereIn('id', [$idA, $idB])->count(), "{$table}: rows visible without a tenant context");

        app(TenantContext::class)->run($a->id, function () use ($table, $row, $a, $b, $idA, $idB, $appendOnly) {
            $this->assertSame([$idA], DB::table($table)->whereIn('id', [$idA, $idB])->pluck('id')->all(), "{$table}: org A sees other orgs' rows");
            if ($appendOnly) {
                $this->assertRlsRejects(fn () => DB::table($table)->insert(array_merge($row($a), ['id' => (string) Str::uuid7(), 'org_id' => $b->id])), "{$table}: org A wrote a row for org B");
                $this->assertWriteDenied(fn () => DB::table($table)->where('id', $idA)->update(['org_id' => $b->id]), "{$table}: app role could update an append-only row");
                $this->assertWriteDenied(fn () => DB::table($table)->where('id', $idA)->delete(), "{$table}: app role could delete an append-only row");

                return;
            }
            $this->assertSame(0, DB::table($table)->where('id', $idB)->update(['org_id' => $b->id]), "{$table}: org A changed org B's row");

            $this->assertRlsRejects(fn () => DB::table($table)->insert(array_merge($row($a), ['id' => (string) Str::uuid7(), 'org_id' => $b->id])), "{$table}: org A wrote a row for org B");
            $this->assertRlsRejects(fn () => DB::table($table)->where('id', $idA)->update(['org_id' => $b->id]), "{$table}: org A moved its row to org B");
        });
    }

    protected function assertWriteDenied(callable $write, string $message): void
    {
        try {
            $write();
        } catch (QueryException $e) {
            $this->assertMatchesRegularExpression('/permission denied|append-only/', $e->getMessage(), $message);

            return;
        }
        $this->fail($message);
    }

    protected function assertRlsRejects(callable $write, string $message): void
    {
        try {
            $write();
        } catch (QueryException $e) {
            $this->assertStringContainsString('row-level security', $e->getMessage(), $message);

            return;
        }
        $this->fail($message);
    }
}
