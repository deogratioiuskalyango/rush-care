<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/** Phase 3: closing cash counts, the credit book, consent and the evening summary log. */
return new class extends Migration
{
    private const LEDGERS = ['rc_cash_counts', 'rc_credit_repayments'];

    public function up(): void
    {
        // A recount is a new row; the latest one for the day counts.
        Schema::create('rc_cash_counts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('shop_id')->constrained('rc_shops');
            $table->date('business_date');
            $table->unsignedBigInteger('user_id')->nullable();
            $table->uuid('staff_id')->nullable();
            $table->unsignedBigInteger('counted_ugx');
            $table->unsignedBigInteger('expected_ugx');
            $table->bigInteger('variance_ugx');
            $table->string('note', 200)->nullable();
            $table->timestamp('occurred_at');
            $table->index(['shop_id', 'business_date']);
        });

        Schema::create('rc_credit_repayments', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('shop_id')->constrained('rc_shops');
            $table->foreignUuid('customer_id')->constrained('rc_customers');
            $table->unsignedBigInteger('amount_ugx');
            $table->string('method', 16); // cash | mtn_momo | airtel_money
            $table->string('reference', 64)->nullable();
            $table->date('business_date');
            $table->unsignedBigInteger('user_id')->nullable();
            $table->timestamp('occurred_at');
            $table->index(['shop_id', 'customer_id']);
            $table->index(['shop_id', 'business_date']);
        });

        Schema::create('rc_daily_summaries', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('shop_id')->constrained('rc_shops');
            $table->date('business_date');
            $table->json('payload');
            $table->string('channel', 12)->nullable(); // whatsapp | sms | none (no phone set)
            $table->timestamp('sent_at')->nullable();
            $table->string('error', 200)->nullable();
            $table->timestamps();
            $table->unique(['shop_id', 'business_date']); // one summary per shop per day, even if two schedulers race
        });

        Schema::table('rc_customers', function (Blueprint $table): void {
            $table->timestamp('consent_sms_at')->nullable();
            $table->unsignedBigInteger('consent_recorded_by')->nullable();
        });

        Schema::table('rc_shops', function (Blueprint $table): void {
            $table->string('summary_phone', 20)->nullable();
        });

        if (DB::getDriverName() === 'mysql') {
            foreach (self::LEDGERS as $table) {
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
        Schema::table('rc_shops', fn (Blueprint $t) => $t->dropColumn('summary_phone'));
        Schema::table('rc_customers', fn (Blueprint $t) => $t->dropColumn(['consent_sms_at', 'consent_recorded_by']));
        Schema::dropIfExists('rc_daily_summaries');
        Schema::dropIfExists('rc_credit_repayments');
        Schema::dropIfExists('rc_cash_counts');
    }
};
