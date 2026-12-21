<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * More about each property: the services connected to it, its use (residential, commercial, ...),
 * its condition, how many streets it faces, the broker's FAL licence when it is not the office's,
 * and when its REGA advertising licence ends.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('properties', function (Blueprint $table) {
            $table->json('utilities')->nullable()->after('amenities');
            $table->string('usage', 30)->nullable()->after('type');
            $table->string('condition', 30)->nullable()->after('usage');
            $table->unsignedTinyInteger('streets_count')->nullable()->after('street_width');
            $table->string('fal_licence', 20)->nullable()->after('ad_license');
            $table->date('ad_license_expires_on')->nullable()->after('fal_licence');
        });
    }

    public function down(): void
    {
        Schema::table('properties', function (Blueprint $table) {
            $table->dropColumn(['utilities', 'usage', 'condition', 'streets_count', 'fal_licence', 'ad_license_expires_on']);
        });
    }
};
