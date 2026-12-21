<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Property types, cities and their districts, managed in Admin > Properties. Properties keep the
 * codes they store; the starting lists come from database/data/real_estate_places.php.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('property_types', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->json('name');
            // A plot or a whole building has no bedrooms or floor number.
            $table->boolean('has_rooms')->default(true);
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('cities', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->json('name');
            $table->json('description')->nullable();
            $table->string('image_path')->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('districts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('city_id')->constrained()->cascadeOnDelete();
            $table->string('code', 40);
            $table->json('name');
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
            $table->unique(['city_id', 'code']);
        });

        $data = require database_path('data/real_estate_places.php');
        $now = now();
        foreach ($data['types'] as $index => [$code, $name, $hasRooms]) {
            DB::table('property_types')->insert(['code' => $code, 'name' => json_encode($name, JSON_UNESCAPED_UNICODE), 'has_rooms' => $hasRooms, 'is_active' => true, 'sort_order' => $index + 1, 'created_at' => $now, 'updated_at' => $now]);
        }
        $position = 0;
        foreach ($data['cities'] as $code => [$name, $districts]) {
            $cityId = DB::table('cities')->insertGetId(['code' => $code, 'name' => json_encode($name, JSON_UNESCAPED_UNICODE), 'is_active' => true, 'sort_order' => ++$position, 'created_at' => $now, 'updated_at' => $now]);
            $order = 0;
            foreach ($districts as $districtCode => $districtName) {
                DB::table('districts')->insert(['city_id' => $cityId, 'code' => $districtCode, 'name' => json_encode($districtName, JSON_UNESCAPED_UNICODE), 'is_active' => true, 'sort_order' => ++$order, 'created_at' => $now, 'updated_at' => $now]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('districts');
        Schema::dropIfExists('cities');
        Schema::dropIfExists('property_types');
    }
};
