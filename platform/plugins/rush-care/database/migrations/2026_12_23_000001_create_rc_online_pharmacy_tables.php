<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Gap pass (online pharmacy): one stock ledger for the shop and the website, trust details on products,
 * brand-to-generic search and refill reminders.
 */
return new class extends Migration
{
    public function up(): void
    {
        // A website product sold from a shop product. One website item = base_units_per_item base units.
        Schema::create('rc_storefront_links', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('shop_id')->constrained('rc_shops');
            $table->unsignedBigInteger('ec_product_id')->unique();
            $table->foreignUuid('shop_product_id')->constrained('rc_shop_products');
            $table->unsignedInteger('base_units_per_item')->default(1);
            $table->timestamps();
        });

        Schema::table('rc_products', function (Blueprint $table): void {
            $table->string('nda_reg_no', 40)->nullable()->after('base_unit');
            $table->boolean('cold_chain')->default(false)->after('nda_reg_no');
        });

        // Brand name → generic name for website search. Only rows a pharmacist reviewed are used.
        Schema::create('rc_search_synonyms', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('term', 80)->unique();
            $table->string('generic', 120);
            $table->unsignedBigInteger('reviewed_by')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
        });

        // Opt-in reorder reminders from the order page. Phone only, with the consent time.
        Schema::create('rc_refill_reminders', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('shop_id')->constrained('rc_shops');
            $table->unsignedBigInteger('ec_order_id')->index();
            $table->string('phone', 20);
            $table->date('remind_on')->index();
            $table->timestamp('consent_at');
            $table->string('token', 40)->unique();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('stopped_at')->nullable();
            $table->timestamps();
            $table->unique(['ec_order_id', 'remind_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rc_refill_reminders');
        Schema::dropIfExists('rc_search_synonyms');
        Schema::table('rc_products', function (Blueprint $table): void {
            $table->dropColumn(['nda_reg_no', 'cold_chain']);
        });
        Schema::dropIfExists('rc_storefront_links');
    }
};
