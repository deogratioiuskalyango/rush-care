<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/*
 * Counter sales. Every id comes from the phone (UUID v7), so a resent sale is a no-op.
 * All three tables are append-only; a void (Phase 2) is a new row, never an edit.
 */
return new class extends Migration
{
    private const APPEND_ONLY = ['rc_sales', 'rc_sale_lines', 'rc_payments'];

    public function up(): void
    {
        Schema::create('rc_sales', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('shop_id')->constrained('rc_shops');
            $table->unsignedBigInteger('user_id')->nullable();   // signed-in seller until staff PINs (Phase 2)
            $table->uuid('staff_id')->nullable();
            $table->uuid('device_id')->nullable();
            $table->timestamp('occurred_at');
            $table->date('business_date');                       // Africa/Kampala
            $table->unsignedBigInteger('total_ugx');
            $table->unsignedBigInteger('discount_ugx')->default(0);
            $table->json('flags')->nullable();                   // oversold, rule_violation:expired, payment_mismatch
            $table->timestamp('synced_at')->useCurrent();
            $table->index(['shop_id', 'business_date']);
        });

        Schema::create('rc_sale_lines', function (Blueprint $table): void {
            $table->uuid('id')->primary();                       // also the id of its `sale` stock movement
            $table->foreignUuid('shop_id')->constrained('rc_shops');
            $table->foreignUuid('sale_id')->constrained('rc_sales');
            $table->foreignUuid('shop_product_id')->constrained('rc_shop_products');
            $table->foreignUuid('batch_id')->constrained('rc_batches');
            $table->unsignedInteger('qty_base_units');
            $table->unsignedBigInteger('unit_price_ugx');
            $table->unsignedBigInteger('line_total_ugx');
            $table->json('flags')->nullable();
        });

        Schema::create('rc_payments', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('shop_id')->constrained('rc_shops');
            $table->foreignUuid('sale_id')->constrained('rc_sales');
            $table->string('method', 16);                        // cash|mtn_momo|airtel_money|credit
            $table->unsignedBigInteger('amount_ugx');
            $table->unsignedBigInteger('tendered_ugx')->nullable();
            $table->unsignedBigInteger('change_ugx')->default(0);
            $table->string('reference', 64)->nullable();
        });

        if (DB::getDriverName() === 'mysql') {
            foreach (self::APPEND_ONLY as $table) {
                foreach (['UPDATE', 'DELETE'] as $event) {
                    $name = $table.'_no_'.strtolower($event);
                    try {
                        DB::unprepared("CREATE TRIGGER {$name} BEFORE {$event} ON {$table} FOR EACH ROW "
                            ."SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '{$table} is append-only'");
                    } catch (Throwable $e) {
                        // shortcut: hosts without trigger rights rely on the AppendOnly trait alone.
                        Log::warning("Rush Care: could not create trigger {$name}.", ['error' => $e->getMessage()]);
                    }
                }
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('rc_payments');
        Schema::dropIfExists('rc_sale_lines');
        Schema::dropIfExists('rc_sales');
    }
};
