<?php

use App\Database\Rls;
use App\Domain\Access\PermissionMatrix;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('organisations', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->string('name');
            $t->string('type'); // self | manufacturer | supplier | buyer | logistics | lab
            $t->char('country', 2);
            $t->string('tax_id')->nullable();
            $t->boolean('is_demo')->default(false);
            $t->timestamps();
        });
        DB::statement("ALTER TABLE organisations ADD CONSTRAINT organisations_type_check CHECK (type IN ('self','manufacturer','supplier','buyer','logistics','lab'))");
        Rls::protect('organisations', 'id');

        Schema::create('companies', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('org_id')->constrained('organisations');
            $t->string('legal_name');
            $t->string('registration_no')->nullable();
            $t->char('country', 2);
            $t->timestamps();
        });
        Rls::protect('companies');

        Schema::create('facilities', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('org_id')->constrained('organisations');
            $t->foreignUuid('company_id')->nullable()->constrained('companies');
            $t->string('name');
            $t->string('kind'); // office | plant | warehouse | lab
            $t->text('address')->nullable();
            $t->boolean('is_gmp')->default(false);
            $t->boolean('is_demo')->default(false);
            $t->timestamps();
            $t->index('org_id');
        });
        DB::statement("ALTER TABLE facilities ADD CONSTRAINT facilities_kind_check CHECK (kind IN ('office','plant','warehouse','lab'))");
        Rls::protect('facilities');

        Schema::create('memberships', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('org_id')->constrained('organisations');
            $t->foreignUuid('user_id')->constrained('users');
            $t->string('status')->default('active'); // active | revoked
            $t->timestamp('expires_at')->nullable(); // auditors are time-boxed
            $t->timestamps();
            $t->unique(['org_id', 'user_id']);
        });
        Rls::protect('memberships');

        Schema::create('membership_roles', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('org_id')->constrained('organisations');
            $t->foreignUuid('membership_id')->constrained('memberships')->cascadeOnDelete();
            $t->string('role');
            $t->foreignUuid('facility_id')->nullable()->constrained('facilities'); // null = all facilities
            $t->timestamps();
            $t->unique(['membership_id', 'role', 'facility_id']);
        });
        $roles = implode(',', array_map(fn ($r) => "'{$r}'", array_keys(PermissionMatrix::ROLES)));
        DB::statement("ALTER TABLE membership_roles ADD CONSTRAINT membership_roles_role_check CHECK (role IN ({$roles}))");
        Rls::protect('membership_roles');

        // Sanctum tokens, keyed to UUID users. Not tenant data: a token belongs to a person.
        Schema::create('personal_access_tokens', function (Blueprint $t) {
            $t->id();
            $t->uuidMorphs('tokenable');
            $t->text('name');
            $t->string('token', 64)->unique();
            $t->text('abilities')->nullable();
            $t->timestamp('last_used_at')->nullable();
            $t->timestamp('expires_at')->nullable()->index();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['personal_access_tokens', 'membership_roles', 'memberships', 'facilities', 'companies', 'organisations'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
