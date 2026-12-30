<?php

use App\Database\Rls;
use App\Domain\Signing\Meaning;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_events', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->bigInteger('seq')->generatedAs()->always(); // insertion order, for reading streams back
            $t->foreignUuid('org_id')->constrained('organisations');
            $t->string('entity_type', 100);
            $t->uuid('entity_id');
            $t->string('action', 50);
            $t->jsonb('before')->nullable();
            $t->jsonb('after')->nullable();
            $t->text('reason')->nullable();
            $t->uuid('user_id')->nullable(); // null = system
            $t->timestampTz('at', 6);
            $t->char('prev_hash', 64);
            $t->char('hash', 64)->unique();
            $t->index(['org_id', 'entity_type', 'entity_id', 'seq']);
        });
        Rls::protect('audit_events');
        Rls::appendOnly('audit_events');

        Schema::create('e_signatures', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('org_id')->constrained('organisations');
            $t->string('entity_type', 100);
            $t->uuid('entity_id');
            $t->char('record_hash', 64); // what exactly was signed
            $t->string('meaning', 20);
            $t->foreignUuid('user_id')->constrained('users');
            $t->string('signer_name'); // manifestation: name as it was at signing
            $t->timestampTz('signed_at', 6);
            $t->text('comment')->nullable();
            $t->string('auth_method', 30); // password | password+totp
            $t->index(['org_id', 'entity_type', 'entity_id']);
        });
        $meanings = implode(',', array_map(fn ($m) => "'{$m->value}'", Meaning::cases()));
        DB::statement("ALTER TABLE e_signatures ADD CONSTRAINT e_signatures_meaning_check CHECK (meaning IN ({$meanings}))");
        Rls::protect('e_signatures');
        Rls::appendOnly('e_signatures');
    }

    public function down(): void
    {
        Schema::dropIfExists('e_signatures');
        Schema::dropIfExists('audit_events');
    }
};
