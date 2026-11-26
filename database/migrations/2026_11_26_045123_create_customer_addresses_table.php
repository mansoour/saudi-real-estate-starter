<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A member's saved delivery addresses (Account → Addresses), picked at checkout; one of them is
 * the default. Same fields as an order's shipping address.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_addresses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('label', 40)->nullable();
            $table->string('name', 120)->nullable();
            $table->string('phone', 20)->nullable();
            $table->char('country', 2);
            $table->string('city', 80);
            $table->string('district', 80)->nullable();
            $table->string('street', 160);
            $table->string('building', 40)->nullable();
            $table->string('postal_code', 12)->nullable();
            $table->string('notes', 300)->nullable();
            $table->boolean('is_default')->default(false);
            $table->timestamps();
            $table->index(['user_id', 'is_default']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_addresses');
    }
};
