<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Properties for sale or rent (staff publish them) and their pictures. Lists of types, cities,
 * districts and amenities are codes from config/real_estate.php.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('properties', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 190);
            $table->string('purpose', 10);
            $table->string('type', 20);
            $table->string('status', 12)->default('draft');
            $table->json('title');
            $table->json('description')->nullable();
            $table->string('city', 40);
            $table->string('district', 60)->nullable();
            $table->json('address')->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->decimal('price', 14, 2);
            $table->string('rent_period', 10)->nullable();
            $table->boolean('negotiable')->default(false);
            $table->decimal('area', 10, 2)->nullable();
            $table->unsignedTinyInteger('bedrooms')->nullable();
            $table->unsignedTinyInteger('bathrooms')->nullable();
            $table->unsignedTinyInteger('living_rooms')->nullable();
            $table->smallInteger('floor')->nullable();
            $table->unsignedSmallInteger('age_years')->nullable();
            $table->unsignedSmallInteger('street_width')->nullable();
            $table->string('facing', 12)->nullable();
            $table->string('furnishing', 16)->nullable();
            $table->json('amenities')->nullable();
            // The advertising licence number every listing must show in Saudi Arabia (REGA).
            $table->string('ad_license', 40)->nullable();
            $table->boolean('is_featured')->default(false);
            $table->unsignedInteger('views')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
            $table->unique('slug');
            $table->index(['status', 'purpose', 'published_at']);
            $table->index(['city', 'district']);
            $table->index('type');
            $table->index('price');
        });

        Schema::create('property_images', function (Blueprint $table) {
            $table->id();
            $table->foreignId('property_id')->constrained()->cascadeOnDelete();
            $table->string('path');
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
            $table->index(['property_id', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('property_images');
        Schema::dropIfExists('properties');
    }
};
