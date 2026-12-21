<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Signing in with a code sent to an email or phone (the sign-in overlay): the codes, kept hashed and
 * single-use (or, for a phone code sent by Tawked, Tawked's verification id: Tawked makes and checks
 * that code), and the verified phone an account signs in with (+9665…, one account per phone).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('login_codes', function (Blueprint $table) {
            $table->id();
            $table->string('channel', 10);
            $table->string('destination', 255);
            $table->string('code_hash', 64)->nullable();
            $table->string('provider_id', 64)->nullable();
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('expires_at');
            $table->timestamp('used_at')->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamps();
            $table->index(['channel', 'destination']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('login_phone', 20)->nullable()->unique()->after('phone');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['login_phone']);
            $table->dropColumn('login_phone');
        });
        Schema::dropIfExists('login_codes');
    }
};
