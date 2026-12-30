<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * An org is the business an owner runs; it can hold several shops. Shops made before this
 * migration keep org_id null until their owner signs in through sign-up or an admin links them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rc_orgs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('name', 160);
            $table->unsignedBigInteger('owner_user_id')->index();
            $table->timestamps();
        });

        Schema::table('rc_shops', function (Blueprint $table): void {
            $table->foreignUuid('org_id')->nullable()->after('id')->constrained('rc_orgs')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('rc_shops', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('org_id');
        });
        Schema::dropIfExists('rc_orgs');
    }
};
