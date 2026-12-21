<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Requests from visitors: a viewing of or interest in a property, a property they want found,
 * a property they offer to list (with pictures), and a valuation. Staff follow each up in
 * Admin > Requests.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('property_requests', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 12);
            $table->string('status', 12)->default('new');
            $table->foreignId('property_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name', 120);
            $table->string('phone', 20);
            $table->string('email')->nullable();
            $table->date('preferred_date')->nullable();
            $table->string('preferred_time', 12)->nullable();
            $table->text('message')->nullable();
            // What the request is about, by kind (purpose, type, city, budget, area, ...).
            $table->json('details')->nullable();
            $table->string('locale', 5)->nullable();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->text('staff_note')->nullable();
            $table->timestamp('handled_at')->nullable();
            // An owner's property listed from this request.
            $table->foreignId('listed_property_id')->nullable()->constrained('properties')->nullOnDelete();
            $table->timestamps();
            $table->index(['kind', 'status', 'created_at']);
            $table->index('status');
        });

        Schema::create('property_request_images', function (Blueprint $table) {
            $table->id();
            $table->foreignId('property_request_id')->constrained()->cascadeOnDelete();
            $table->string('path');
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('property_request_images');
        Schema::dropIfExists('property_requests');
    }
};
