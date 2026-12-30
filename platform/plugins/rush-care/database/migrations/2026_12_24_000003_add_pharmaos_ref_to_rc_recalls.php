<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Recalls pushed by PharmaOS: its recall id (one recall per id) and no Rush Care user behind them. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rc_recalls', function (Blueprint $table): void {
            $table->string('pharmaos_ref', 64)->nullable()->unique()->after('id');
            $table->unsignedBigInteger('entered_by')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('rc_recalls', function (Blueprint $table): void {
            $table->dropUnique(['pharmaos_ref']);
            $table->dropColumn('pharmaos_ref');
        });
    }
};
