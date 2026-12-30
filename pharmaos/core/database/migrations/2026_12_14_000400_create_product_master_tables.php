<?php

use App\Database\Rls;
use App\Domain\Products\Registration;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private function check(string $table, string $column, array $values): void
    {
        $list = implode(',', array_map(fn ($v) => "'{$v}'", $values));
        DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$table}_{$column}_check CHECK ({$column} IN ({$list}))");
    }

    public function up(): void
    {
        $review = ['needs_pharmacist_review', 'reviewed'];

        Schema::create('substances', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('org_id')->constrained('organisations');
            $t->string('inn_name');
            $t->string('role', 20); // API | excipient
            $t->string('cas_no', 20)->nullable();
            $t->string('pharmacopoeia', 20)->nullable();
            $t->text('notes')->nullable();
            $t->string('clinical_review_status', 30)->default('needs_pharmacist_review');
            $t->timestamps();
            $t->unique(['org_id', 'inn_name', 'role']);
        });
        $this->check('substances', 'role', ['API', 'excipient']);
        $this->check('substances', 'clinical_review_status', $review);
        Rls::protect('substances');

        Schema::create('materials', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('org_id')->constrained('organisations');
            $t->string('code', 50);
            $t->string('name');
            $t->string('kind', 20);
            $t->foreignUuid('substance_id')->nullable()->constrained('substances');
            $t->string('uom', 10);
            $t->unsignedSmallInteger('shelf_life_months')->nullable();
            $t->string('storage_condition')->nullable();
            $t->boolean('is_demo')->default(false);
            $t->timestamps();
            $t->unique(['org_id', 'code']);
        });
        $this->check('materials', 'kind', ['API', 'excipient', 'primary_pack', 'secondary_pack', 'label']);
        Rls::protect('materials');

        Schema::create('products', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('org_id')->constrained('organisations');
            $t->string('code', 50);
            $t->string('generic_name');
            $t->string('brand_name')->nullable();
            $t->string('dosage_form', 60);
            $t->string('strength_text', 100);
            $t->string('route', 40);
            $t->string('therapeutic_class')->nullable();
            $t->string('status', 20)->default('idea');
            $t->string('clinical_review_status', 30)->default('needs_pharmacist_review');
            $t->boolean('is_demo')->default(false);
            $t->timestamps();
            $t->unique(['org_id', 'code']);
        });
        $this->check('products', 'status', ['idea', 'development', 'registered', 'marketed', 'discontinued']);
        $this->check('products', 'clinical_review_status', $review);
        Rls::protect('products');

        Schema::create('product_components', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('org_id')->constrained('organisations');
            $t->foreignUuid('product_id')->constrained('products')->cascadeOnDelete();
            $t->foreignUuid('substance_id')->constrained('substances');
            $t->decimal('quantity', 18, 6);
            $t->string('uom', 10);
            $t->string('role', 20)->default('active');
            $t->timestamps();
        });
        $this->check('product_components', 'role', ['active', 'excipient']);
        Rls::protect('product_components');

        Schema::create('packs', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('org_id')->constrained('organisations');
            $t->foreignUuid('product_id')->constrained('products');
            $t->string('gtin', 14)->nullable();
            $t->string('description');
            $t->unsignedInteger('units_per_pack');
            $t->string('base_unit', 20); // tablet, capsule, ml, sachet...
            $t->timestamps();
            $t->unique(['org_id', 'gtin']);
        });
        Rls::protect('packs');

        Schema::create('registrations', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('org_id')->constrained('organisations');
            $t->foreignUuid('product_id')->constrained('products');
            $t->char('country', 2);
            $t->string('authority', 10);
            $t->string('number', 60)->nullable();
            $t->string('status', 20)->default('planned');
            $t->string('holder_name')->nullable(); // marketing authorisation holder; may be a partner
            $t->date('submitted_on')->nullable();
            $t->date('granted_on')->nullable();
            $t->date('expires_on')->nullable();
            $t->foreignUuid('document_id')->nullable()->constrained('documents');
            $t->timestamps();
            $t->index(['org_id', 'product_id', 'country']);
        });
        $this->check('registrations', 'status', Registration::STATUSES);
        $this->check('registrations', 'authority', array_keys(Registration::AUTHORITIES));
        Rls::protect('registrations');
    }

    public function down(): void
    {
        foreach (['registrations', 'packs', 'product_components', 'products', 'materials', 'substances'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
