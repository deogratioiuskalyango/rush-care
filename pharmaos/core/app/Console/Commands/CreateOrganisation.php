<?php

namespace App\Console\Commands;

use App\Domain\Access\PermissionMatrix;
use App\Models\Membership;
use App\Models\MembershipRole;
use App\Models\Organisation;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Onboard an organisation and its first admin. The only place a new tenant is created. */
class CreateOrganisation extends Command
{
    protected $signature = 'pharmaos:create-org {name} {--type=self} {--country=UG} {--admin-email=} {--admin-name=Administrator} {--role=admin} {--demo}';

    protected $description = 'Create an organisation and give a user the admin role in it';

    public function handle(): int
    {
        $type = $this->option('type');
        $email = $this->option('admin-email');
        $role = $this->option('role');
        if (! in_array($type, Organisation::TYPES, true) || ! filter_var($email, FILTER_VALIDATE_EMAIL) || ! isset(PermissionMatrix::ROLES[$role])) {
            $this->error('Give a valid --type ('.implode(', ', Organisation::TYPES).'), --admin-email and --role.');

            return self::INVALID;
        }

        [$org, $password] = TenantContext::system(fn (string $c) => DB::connection($c)->transaction(function () use ($c, $type, $email, $role) {
            $org = Organisation::on($c)->create([
                'name' => $this->argument('name'), 'type' => $type,
                'country' => strtoupper($this->option('country')), 'is_demo' => (bool) $this->option('demo'),
            ]);
            $user = User::on($c)->where('email', $email)->first();
            $password = null;
            if (! $user) {
                $password = Str::password(20);
                $user = User::on($c)->create(['name' => $this->option('admin-name'), 'email' => $email, 'password' => $password]);
            }
            $m = Membership::on($c)->create(['org_id' => $org->id, 'user_id' => $user->id, 'status' => 'active']);
            MembershipRole::on($c)->create(['org_id' => $org->id, 'membership_id' => $m->id, 'role' => $role]);

            return [$org, $password];
        }));

        $this->info("Organisation {$org->name} created: {$org->id}");
        if ($password) {
            $this->warn("New user {$email}. One-time password (shown once, change it at first sign-in): {$password}");
        }

        return self::SUCCESS;
    }
}
