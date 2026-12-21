<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Forms staff add themselves (Admin > Properties > Request forms): their name and introduction, at /forms/{key}. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('request_forms', function (Blueprint $table) {
            $table->boolean('is_custom')->default(false)->after('key');
            $table->json('name')->nullable()->after('is_custom');
            $table->json('intro')->nullable()->after('name');
            $table->unsignedSmallInteger('sort_order')->default(0)->after('fields');
        });
    }

    public function down(): void
    {
        Schema::table('request_forms', function (Blueprint $table) {
            $table->dropColumn(['is_custom', 'name', 'intro', 'sort_order']);
        });
    }
};
