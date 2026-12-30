<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rc_delivery_zones', function (Blueprint $table): void {
            $table->json('area')->nullable()->after('keywords'); // GeoJSON Polygon/MultiPolygon drawn on the admin map
            $table->string('color', 7)->nullable()->after('area');
        });
    }

    public function down(): void
    {
        Schema::table('rc_delivery_zones', function (Blueprint $table): void {
            $table->dropColumn(['area', 'color']);
        });
    }
};
