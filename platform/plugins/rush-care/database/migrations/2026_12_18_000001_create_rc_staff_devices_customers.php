<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Phase 2: paired counter phones, staff who sign in on them with a PIN, credit customers,
 * and the sale fields for discounts and credit. Customers are created on the phone (client id).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rc_staff', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('shop_id')->constrained('rc_shops');
            $table->string('name', 80);
            $table->string('role', 16);                              // attendant|pharmacist|owner
            $table->string('pin_hash', 64);                          // PBKDF2-SHA256 hex, checked on the phone
            $table->string('pin_salt', 32);
            $table->unsignedInteger('pin_iterations');
            $table->unsignedBigInteger('discount_limit_ugx')->default(0);
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('rc_devices', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('shop_id')->constrained('rc_shops');
            $table->string('label', 60);
            $table->unsignedBigInteger('registered_by');
            $table->string('pair_code_hash', 64)->nullable()->unique(); // sha256 of the one-time code
            $table->timestamp('pair_expires_at')->nullable();
            $table->timestamp('paired_at')->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
        });

        Schema::create('rc_customers', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('shop_id')->constrained('rc_shops');
            $table->string('name', 80);
            $table->string('phone', 20)->nullable();
            $table->timestamps();
            $table->index(['shop_id', 'name']);
        });

        Schema::table('rc_sales', function (Blueprint $table): void {
            $table->uuid('customer_id')->nullable()->after('device_id');
            $table->string('discount_reason', 120)->nullable()->after('discount_ugx');
        });
    }

    public function down(): void
    {
        Schema::table('rc_sales', function (Blueprint $table): void {
            $table->dropColumn(['customer_id', 'discount_reason']);
        });
        Schema::dropIfExists('rc_customers');
        Schema::dropIfExists('rc_devices');
        Schema::dropIfExists('rc_staff');
    }
};
