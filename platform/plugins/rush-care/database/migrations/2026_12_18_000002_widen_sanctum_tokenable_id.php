<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Counter phones (rc_devices) have UUID ids and hold Sanctum tokens. Laravel's default
 * personal_access_tokens.tokenable_id is a bigint, which can't store them. A 36-character
 * string holds both UUIDs and the integer ids of Botble users.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('personal_access_tokens', function (Blueprint $table): void {
            $table->string('tokenable_id', 36)->change();
        });
    }

    public function down(): void
    {
        // Only safe while no device tokens exist; revoke devices first.
        Schema::table('personal_access_tokens', function (Blueprint $table): void {
            $table->unsignedBigInteger('tokenable_id')->change();
        });
    }
};
