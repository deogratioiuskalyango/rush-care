<?php

use App\Database\Rls;
use App\Domain\Documents\DocumentWorkflow;
use App\Domain\Signing\Meaning;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Meaning list grew (acknowledged): keep the DB check in step with the enum.
        $meanings = implode(',', array_map(fn ($m) => "'{$m->value}'", Meaning::cases()));
        DB::statement('ALTER TABLE e_signatures DROP CONSTRAINT e_signatures_meaning_check');
        DB::statement("ALTER TABLE e_signatures ADD CONSTRAINT e_signatures_meaning_check CHECK (meaning IN ({$meanings}))");

        Schema::create('documents', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('org_id')->constrained('organisations');
            $t->string('number', 50); // e.g. SOP-QA-001
            $t->string('title');
            $t->string('type', 20);
            $t->foreignUuid('owner_id')->constrained('users');
            $t->timestamps();
            $t->unique(['org_id', 'number']);
        });
        DB::statement("ALTER TABLE documents ADD CONSTRAINT documents_type_check CHECK (type IN ('SOP','spec','MBR','protocol','report','policy','dossier'))");
        Rls::protect('documents');

        Schema::create('document_versions', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('org_id')->constrained('organisations');
            $t->foreignUuid('document_id')->constrained('documents');
            $t->unsignedInteger('version');
            $t->string('status', 20)->default('draft');
            $t->text('change_summary');
            $t->string('file_path');
            $t->string('file_name');
            $t->char('file_sha256', 64);
            $t->unsignedBigInteger('file_size');
            $t->foreignUuid('author_id')->constrained('users');
            $t->boolean('ai_drafted')->default(false);
            $t->date('effective_from')->nullable();
            $t->date('review_due')->nullable();
            $t->timestampTz('submitted_at')->nullable();
            $t->timestampTz('decided_at')->nullable();
            $t->timestamps();
            $t->unique(['document_id', 'version']);
        });
        $statuses = implode(',', array_map(fn ($s) => "'{$s}'", DocumentWorkflow::STATUSES));
        DB::statement("ALTER TABLE document_versions ADD CONSTRAINT document_versions_status_check CHECK (status IN ({$statuses}))");
        // At most one effective and one open (draft/in review) version per document, enforced by the database too.
        DB::statement("CREATE UNIQUE INDEX document_versions_one_effective ON document_versions (document_id) WHERE status = 'effective'");
        DB::statement("CREATE UNIQUE INDEX document_versions_one_open ON document_versions (document_id) WHERE status IN ('draft','in_review')");
        Rls::protect('document_versions');

        Schema::create('training_records', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('org_id')->constrained('organisations');
            $t->foreignUuid('document_version_id')->constrained('document_versions');
            $t->foreignUuid('user_id')->constrained('users');
            $t->foreignUuid('signature_id')->constrained('e_signatures');
            $t->timestampTz('acknowledged_at', 6);
            $t->unique(['document_version_id', 'user_id']);
        });
        Rls::protect('training_records');
        Rls::appendOnly('training_records');
    }

    public function down(): void
    {
        Schema::dropIfExists('training_records');
        Schema::dropIfExists('document_versions');
        Schema::dropIfExists('documents');
    }
};
