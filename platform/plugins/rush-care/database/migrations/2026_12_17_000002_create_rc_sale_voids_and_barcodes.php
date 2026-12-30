<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/*
 * Voids: one append-only row per voided sale (the sale itself is never edited) plus reversing
 * `void` stock movements. Barcodes: one optional code per shop product for scanner lookup.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rc_sale_voids', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('shop_id')->constrained('rc_shops');
            $table->foreignUuid('sale_id')->unique()->constrained('rc_sales');
            $table->unsignedBigInteger('user_id');
            $table->string('reason', 255);
            $table->timestamp('occurred_at');
        });

        Schema::table('rc_shop_products', function (Blueprint $table): void {
            $table->string('barcode', 64)->nullable()->after('local_name');
            $table->index(['shop_id', 'barcode']);
        });

        if (DB::getDriverName() === 'mysql') {
            foreach (['UPDATE', 'DELETE'] as $event) {
                $name = 'rc_sale_voids_no_'.strtolower($event);
                try {
                    DB::unprepared("CREATE TRIGGER {$name} BEFORE {$event} ON rc_sale_voids FOR EACH ROW "
                        ."SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'rc_sale_voids is append-only'");
                } catch (Throwable $e) {
                    // shortcut: hosts without trigger rights rely on the AppendOnly trait alone.
                    Log::warning("Rush Care: could not create trigger {$name}.", ['error' => $e->getMessage()]);
                }
            }
        }
    }

    public function down(): void
    {
        Schema::table('rc_shop_products', function (Blueprint $table): void {
            $table->dropIndex(['shop_id', 'barcode']);
            $table->dropColumn('barcode');
        });
        Schema::dropIfExists('rc_sale_voids');
    }
};
