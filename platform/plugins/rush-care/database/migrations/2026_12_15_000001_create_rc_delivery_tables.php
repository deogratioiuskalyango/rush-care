<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Home delivery for storefront orders (PHASES Track B, S3).
 * shortcut: no shop_id yet. The online store is one shop (Rush Care Pharmacy);
 * add shop_id + BelongsToShop when Phase 0 tenancy lands.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rc_delivery_zones', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('name', 120);
            $table->json('keywords');               // area names matched against the delivery address
            $table->string('eta_text', 120)->nullable(); // shown to staff, e.g. "Same day"
            $table->boolean('active')->default(true);
            $table->unsignedInteger('order')->default(0);
            $table->timestamps();
        });

        Schema::create('rc_riders', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('name', 120);
            $table->string('phone', 32);
            $table->char('token_hash', 64)->nullable()->unique(); // sha256 of the rider's private link token
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('rc_deliveries', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->unsignedBigInteger('order_id')->unique();
            $table->unsignedBigInteger('shipment_id')->nullable();
            $table->foreignUuid('zone_id')->nullable()->constrained('rc_delivery_zones')->nullOnDelete();
            $table->foreignUuid('rider_id')->nullable()->constrained('rc_riders')->nullOnDelete();
            $table->string('status', 24)->default('pending')->index();
            $table->string('recipient_name', 160);
            $table->string('recipient_phone', 32);
            $table->text('address');
            $table->unsignedBigInteger('fee_ugx')->default(0);
            $table->unsignedBigInteger('cod_amount_ugx')->default(0); // cash the rider collects; 0 if paid online
            $table->string('otp_hash')->nullable();
            $table->unsignedTinyInteger('otp_tries')->default(0);
            $table->string('failed_reason', 255)->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamps();
        });

        Schema::create('rc_delivery_events', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('delivery_id')->constrained('rc_deliveries')->cascadeOnDelete();
            $table->string('status', 24);
            $table->string('note', 255)->nullable();
            $table->string('actor_type', 16); // admin | rider | system
            $table->string('actor_id', 64)->nullable();
            $table->timestamp('occurred_at');
            $table->index(['delivery_id', 'occurred_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rc_delivery_events');
        Schema::dropIfExists('rc_deliveries');
        Schema::dropIfExists('rc_riders');
        Schema::dropIfExists('rc_delivery_zones');
    }
};
