<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Phase 5: billing, sign-in security (ported from IRON), onboarding state. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rc_subscriptions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('shop_id')->unique()->constrained('rc_shops');
            $table->string('plan', 24)->default('standard');
            $table->date('paid_until');            // last day covered, shop time
            $table->timestamps();
        });

        // Money asked for and money received. Rush Care never holds funds: payments go through a licensed aggregator.
        Schema::create('rc_invoices', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('shop_id')->constrained('rc_shops');
            $table->string('kind', 16);            // monthly | setup
            $table->unsignedSmallInteger('months')->default(0);
            $table->unsignedBigInteger('amount_ugx');
            $table->string('status', 12)->default('pending'); // pending | paid | failed
            $table->string('provider', 16);         // manual | pesapal
            $table->string('provider_ref', 120)->nullable()->unique();
            $table->timestamp('paid_at')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('marked_paid_by')->nullable(); // set when a Rush Care admin confirms by hand
            $table->string('note', 200)->nullable();
            $table->timestamps();
            $table->index(['shop_id', 'status']);
        });

        Schema::create('rc_login_challenges', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id')->index();
            $table->string('code_hash', 100);
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('expires_at');
            $table->timestamp('consumed_at')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamps();
        });

        Schema::create('rc_trusted_devices', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id')->index();
            $table->string('token_hash', 64)->unique(); // sha256 of the cookie token; the token itself is never stored
            $table->string('label', 120)->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at');
            $table->timestamps();
        });

        Schema::table('rc_shops', function (Blueprint $table): void {
            $table->timestamp('setup_done_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('rc_shops', fn (Blueprint $t) => $t->dropColumn('setup_done_at'));
        foreach (['rc_trusted_devices', 'rc_login_challenges', 'rc_invoices', 'rc_subscriptions'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
