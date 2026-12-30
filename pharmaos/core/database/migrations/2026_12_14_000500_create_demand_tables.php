<?php

use App\Database\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('demand_sources', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('org_id')->constrained('organisations');
            $t->string('name');
            $t->string('kind', 30);
            $t->string('region', 100);
            $t->foreignUuid('consent_document_id')->nullable()->constrained('documents');
            $t->date('consent_expires_on')->nullable();
            $t->string('status', 20)->default('active');
            $t->char('key_hash', 64)->nullable(); // sha256 of the ingest key; the key is shown once
            $t->timestampTz('key_issued_at')->nullable();
            $t->timestampTz('last_received_at')->nullable();
            $t->boolean('is_demo')->default(false);
            $t->timestamps();
        });
        DB::statement("ALTER TABLE demand_sources ADD CONSTRAINT demand_sources_kind_check CHECK (kind IN ('rushcare_shop','partner_pharmacy','wholesaler','institution','tender','public_dataset'))");
        DB::statement("ALTER TABLE demand_sources ADD CONSTRAINT demand_sources_status_check CHECK (status IN ('active','suspended'))");
        Rls::protect('demand_sources');

        // Raw sell-through as sent. Never updated; mapping to products happens at read time.
        Schema::create('demand_observations', function (Blueprint $t) {
            $t->uuid('id')->primary(); // client-made UUID v7: resending is harmless
            $t->foreignUuid('org_id')->constrained('organisations');
            $t->foreignUuid('source_id')->constrained('demand_sources');
            $t->string('external_code', 100);
            $t->string('external_name')->nullable();
            $t->date('period_start');
            $t->date('period_end');
            $t->bigInteger('qty_sold');
            $t->bigInteger('qty_on_hand')->nullable();
            $t->smallInteger('stockout_days')->nullable();
            $t->string('uom', 20);
            $t->bigInteger('price_minor')->nullable();
            $t->char('currency', 3)->nullable();
            $t->boolean('is_demo')->default(false);
            $t->timestampTz('received_at', 6);
            $t->unique(['source_id', 'external_code', 'period_start', 'period_end'], 'demand_observations_one_per_period');
            $t->index(['org_id', 'external_code', 'period_start']);
        });
        DB::statement('ALTER TABLE demand_observations ADD CONSTRAINT demand_observations_qty_check CHECK (qty_sold >= 0 AND (qty_on_hand IS NULL OR qty_on_hand >= 0) AND period_end >= period_start)');
        Rls::protect('demand_observations');
        Rls::appendOnly('demand_observations');

        Schema::create('product_mappings', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('org_id')->constrained('organisations');
            $t->foreignUuid('source_id')->nullable()->constrained('demand_sources'); // null = every source
            $t->string('external_code', 100);
            $t->foreignUuid('product_id')->constrained('products');
            $t->foreignUuid('confirmed_by')->constrained('users');
            $t->timestamps();
        });
        DB::statement('CREATE UNIQUE INDEX product_mappings_unique ON product_mappings (org_id, COALESCE(source_id, \'00000000-0000-0000-0000-000000000000\'::uuid), external_code)');
        Rls::protect('product_mappings');

        Schema::create('forecast_runs', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('org_id')->constrained('organisations');
            $t->foreignUuid('product_id')->constrained('products');
            $t->string('region', 100)->nullable();
            $t->unsignedSmallInteger('horizon_weeks');
            $t->string('status', 30);
            $t->string('method', 50)->nullable();
            $t->decimal('wape', 8, 4)->nullable();
            $t->string('model_version', 50);
            $t->jsonb('input'); // the weekly series sent, so the run can be reproduced
            $t->jsonb('result');
            $t->foreignUuid('requested_by')->nullable()->constrained('users');
            $t->timestampTz('created_at', 6);
        });
        Rls::protect('forecast_runs');
        Rls::appendOnly('forecast_runs');
    }

    public function down(): void
    {
        foreach (['forecast_runs', 'product_mappings', 'demand_observations', 'demand_sources'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
