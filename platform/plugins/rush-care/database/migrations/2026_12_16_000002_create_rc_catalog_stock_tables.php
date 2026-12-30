<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/*
 * Medicine master list, shop catalog, batches and the stock ledger.
 * Batches hang off rc_shop_products (not rc_products) so shop-only items
 * (NON_MEDICINE, no master row) can hold stock too.
 */
return new class extends Migration
{
    /** Ledger tables: insert only. */
    private const APPEND_ONLY = ['rc_stock_movements', 'rc_audit_log'];

    public function up(): void
    {
        Schema::create('rc_products', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('name', 200)->index();
            $table->string('generic_name', 200)->nullable()->index();
            $table->string('strength', 60)->nullable();
            $table->string('form', 60)->nullable();
            $table->string('drug_class', 16)->default('UNCLASSIFIED'); // A|B1|B2|C|EXEMPT|NON_MEDICINE|UNCLASSIFIED
            $table->boolean('is_antimicrobial')->default(false);
            $table->string('base_unit', 24)->default('tablet');
            $table->string('review_note', 255)->nullable();
            $table->unsignedBigInteger('reviewed_by')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('rc_pack_units', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('product_id')->constrained('rc_products')->cascadeOnDelete();
            $table->string('name', 24);              // strip, box, bottle
            $table->unsignedInteger('base_units');   // e.g. box = 100 tablets
            $table->timestamps();
            $table->unique(['product_id', 'name']);
        });

        Schema::create('rc_shop_products', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('shop_id')->constrained('rc_shops')->cascadeOnDelete();
            $table->foreignUuid('product_id')->nullable()->constrained('rc_products');
            $table->string('local_name', 200)->nullable();        // shop-only items (NON_MEDICINE)
            $table->unsignedBigInteger('price_per_base_unit_ugx');
            $table->json('pack_prices')->nullable();              // {"strip": 1000, "box": 9000}
            $table->unsignedInteger('reorder_level')->default(0); // base units
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->unique(['shop_id', 'product_id']);
        });

        Schema::create('rc_suppliers', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('shop_id')->constrained('rc_shops')->cascadeOnDelete();
            $table->string('name', 160);
            $table->string('phone', 32)->nullable();
            $table->timestamps();
            $table->unique(['shop_id', 'name']);
        });

        Schema::create('rc_batches', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('shop_id')->constrained('rc_shops')->cascadeOnDelete();
            $table->foreignUuid('shop_product_id')->constrained('rc_shop_products');
            $table->string('batch_no', 64);
            $table->date('expiry_date');
            $table->unsignedBigInteger('unit_cost_ugx');          // per base unit
            $table->foreignUuid('supplier_id')->nullable()->constrained('rc_suppliers');
            $table->string('blocked_reason', 24)->nullable();     // recalled
            $table->uuid('recall_id')->nullable();
            $table->timestamps();
            $table->unique(['shop_product_id', 'batch_no']);
            $table->index(['shop_id', 'expiry_date']);
        });

        Schema::create('rc_stock_movements', function (Blueprint $table): void {
            $table->uuid('id')->primary();                        // client UUID v7 for device events
            $table->foreignUuid('shop_id')->constrained('rc_shops');
            $table->foreignUuid('batch_id')->constrained('rc_batches');
            $table->integer('qty_base_units');                    // signed: + in, - out
            $table->string('kind', 12);                           // receive|sale|return|adjust|expire|recall|void
            $table->string('ref_type', 24)->nullable();
            $table->uuid('ref_id')->nullable();
            $table->string('reason_code', 32)->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->uuid('staff_id')->nullable();
            $table->uuid('device_id')->nullable();
            $table->timestamp('occurred_at');
            $table->timestamp('synced_at')->nullable();
            $table->json('flags')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['shop_id', 'batch_id']);
            $table->index(['ref_type', 'ref_id']);
        });

        Schema::create('rc_audit_log', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('shop_id')->constrained('rc_shops');
            $table->string('actor_type', 8);                      // user|staff|system
            $table->string('actor_id', 64)->nullable();
            $table->string('action', 48);
            $table->string('subject_type', 48)->nullable();
            $table->uuid('subject_id')->nullable();
            $table->json('after')->nullable();
            $table->timestamp('occurred_at');
            $table->index(['shop_id', 'occurred_at']);
        });

        $this->appendOnlyTriggers();
    }

    public function down(): void
    {
        foreach (['rc_audit_log', 'rc_stock_movements', 'rc_batches', 'rc_suppliers', 'rc_shop_products', 'rc_pack_units', 'rc_products'] as $table) {
            Schema::dropIfExists($table);
        }
    }

    /**
     * shortcut: shared hosts with binary logging may refuse CREATE TRIGGER without SUPER;
     * then the AppendOnly model trait is the only guard. Upgrade: VPS or log_bin_trust_function_creators.
     */
    private function appendOnlyTriggers(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        foreach (self::APPEND_ONLY as $table) {
            foreach (['UPDATE', 'DELETE'] as $event) {
                $name = $table.'_no_'.strtolower($event);
                try {
                    DB::unprepared("CREATE TRIGGER {$name} BEFORE {$event} ON {$table} FOR EACH ROW "
                        ."SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '{$table} is append-only'");
                } catch (Throwable $e) {
                    Log::warning("Rush Care: could not create trigger {$name}; AppendOnly trait still guards it.", ['error' => $e->getMessage()]);
                }
            }
        }
    }
};
