<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Phase 7 referral: one free month for both shops once the referred shop pays its first month. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rc_shops', function (Blueprint $table): void {
            $table->string('referral_code', 8)->nullable()->unique();
            $table->foreignUuid('referred_by_shop_id')->nullable()->constrained('rc_shops');
        });

        foreach (DB::table('rc_shops')->whereNull('referral_code')->pluck('id') as $id) {
            DB::table('rc_shops')->where('id', $id)->update(['referral_code' => self::code()]);
        }
    }

    private static function code(): string
    {
        do {
            $code = substr(str_shuffle(str_repeat('ABCDEFGHJKMNPQRSTUVWXYZ23456789', 2)), 0, 6);
        } while (DB::table('rc_shops')->where('referral_code', $code)->exists());

        return $code;
    }

    public function down(): void
    {
        Schema::table('rc_shops', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('referred_by_shop_id');
            $table->dropUnique(['referral_code']);
            $table->dropColumn('referral_code');
        });
    }
};
