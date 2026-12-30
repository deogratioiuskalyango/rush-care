<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Shops and who may work in them (pulled forward from Phase 0 for the counter).
 * shortcut: no rc_orgs table yet; every shop stands alone. Add rc_orgs when an owner runs two shops.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rc_shops', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('name', 160);
            $table->string('outlet_type', 24); // drug_shop | retail_pharmacy
            $table->string('nda_licence_no', 64)->nullable();
            $table->string('district', 80)->nullable();
            $table->time('closing_time')->default('20:00:00');
            $table->string('timezone', 40)->default('Africa/Kampala');
            $table->timestamps();
        });

        Schema::create('rc_memberships', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->unsignedBigInteger('user_id');
            $table->foreignUuid('shop_id')->constrained('rc_shops')->cascadeOnDelete();
            $table->string('role', 16); // owner | pharmacist | admin
            $table->timestamps();
            $table->unique(['user_id', 'shop_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rc_memberships');
        Schema::dropIfExists('rc_shops');
    }
};
