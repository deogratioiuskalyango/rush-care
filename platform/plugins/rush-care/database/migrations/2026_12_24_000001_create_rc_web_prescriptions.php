<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Prescriptions sent from the website before an order exists. Health data (DPPA 2019): name, phone and
 * note are encrypted in the table, the photo is encrypted on the private disk, and every upload, view and
 * review is a row in rc_web_prescription_access (append-only).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rc_web_prescriptions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('reference', 12)->unique();       // RX-XXXXXX, shown to the customer
            $table->text('name');
            $table->text('phone');
            $table->string('area', 120)->nullable();
            $table->text('note')->nullable();
            $table->string('photo_path', 200);
            $table->unsignedBigInteger('ec_order_id')->nullable()->index();
            $table->string('status', 16)->default('received'); // received | checked | rejected
            $table->unsignedBigInteger('reviewed_by')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_note')->nullable();
            $table->timestamp('consent_at');
            $table->timestamps();
            $table->index(['status', 'created_at']);
        });

        Schema::create('rc_web_prescription_access', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('web_prescription_id')->constrained('rc_web_prescriptions');
            $table->unsignedBigInteger('user_id')->nullable(); // null = the customer, on upload
            $table->string('action', 24);                      // upload | view | checked | rejected | linked
            $table->timestamp('occurred_at');
            $table->index(['web_prescription_id', 'occurred_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rc_web_prescription_access');
        Schema::dropIfExists('rc_web_prescriptions');
    }
};
