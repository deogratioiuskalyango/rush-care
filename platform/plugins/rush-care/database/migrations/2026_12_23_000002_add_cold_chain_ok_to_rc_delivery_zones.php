<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Zones where riders can deliver keep-cold medicines (cool box, short route). Off until the owner says so. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rc_delivery_zones', function (Blueprint $table): void {
            $table->boolean('cold_chain_ok')->default(false)->after('active');
        });
    }

    public function down(): void
    {
        Schema::table('rc_delivery_zones', function (Blueprint $table): void {
            $table->dropColumn('cold_chain_ok');
        });
    }
};
