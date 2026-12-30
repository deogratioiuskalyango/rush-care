<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Phase 4: recalls, prescriptions (health data, encrypted), consent history, customer erasure. */
return new class extends Migration
{
    public function up(): void
    {
        // Entered by Rush Care admins from an NDA notice; applies to every shop holding the batches.
        Schema::create('rc_recalls', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('product_id')->constrained('rc_products');
            $table->json('batch_nos');
            $table->string('source_url', 500);
            $table->date('issued_on');
            $table->string('note', 300)->nullable();
            $table->unsignedBigInteger('entered_by');
            $table->unsignedInteger('batches_blocked')->default(0);
            $table->timestamps();
        });

        // One per sale. Name fields are Laravel-encrypted (text columns); the photo is encrypted on the private disk.
        Schema::create('rc_prescriptions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('shop_id')->constrained('rc_shops');
            $table->foreignUuid('sale_id')->unique()->constrained('rc_sales');
            $table->text('prescriber_name');
            $table->text('prescriber_facility')->nullable();
            $table->text('patient_name');
            $table->date('issued_on');
            $table->string('photo_path', 200)->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->uuid('staff_id')->nullable();
            $table->timestamps();
            $table->index(['shop_id', 'issued_on']);
        });

        Schema::create('rc_consents', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('shop_id')->constrained('rc_shops');
            $table->string('subject_type', 24); // customer
            $table->uuid('subject_id');
            $table->string('purpose', 32);      // credit_sms
            $table->timestamp('granted_at');
            $table->timestamp('revoked_at')->nullable();
            $table->unsignedBigInteger('recorded_by')->nullable();
            $table->index(['shop_id', 'subject_type', 'subject_id']);
        });

        Schema::table('rc_customers', function (Blueprint $table): void {
            $table->timestamp('erased_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('rc_customers', fn (Blueprint $t) => $t->dropColumn('erased_at'));
        Schema::dropIfExists('rc_consents');
        Schema::dropIfExists('rc_prescriptions');
        Schema::dropIfExists('rc_recalls');
    }
};
