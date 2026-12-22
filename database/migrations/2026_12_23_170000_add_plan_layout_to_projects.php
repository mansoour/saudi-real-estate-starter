<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A project's plan as a template (App\Models\Project::planLayout()): its blocks, how many plots a
 * row, its streets and what fills each half block (plots, a park, a mosque…).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->json('plan_layout')->nullable()->after('plan_path');
        });
    }

    public function down(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->dropColumn('plan_layout');
        });
    }
};
