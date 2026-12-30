<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The map pin the customer dropped at checkout, so the rider can navigate to it. Coordinates, not money. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rc_deliveries', function (Blueprint $table): void {
            $table->decimal('pin_lat', 9, 6)->nullable()->after('address');
            $table->decimal('pin_lng', 9, 6)->nullable()->after('pin_lat');
        });
    }

    public function down(): void
    {
        Schema::table('rc_deliveries', function (Blueprint $table): void {
            $table->dropColumn(['pin_lat', 'pin_lng']);
        });
    }
};
