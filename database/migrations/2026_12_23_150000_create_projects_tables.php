<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Projects: land plans and real estate developments (App\Models\Project), their pictures and their
 * plots or units, each with its area, price, whether it is available, reserved or sold, and its shape
 * on the plan picture when staff have drawn it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('projects', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 120)->unique();
            $table->string('kind', 20)->default('land');
            $table->json('title');
            $table->json('description')->nullable();
            $table->json('features')->nullable();
            $table->string('city', 40)->nullable();
            $table->string('district', 60)->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->string('plan_path')->nullable();
            $table->string('brochure_path')->nullable();
            $table->unsignedInteger('brochure_size')->nullable();
            $table->string('status', 20)->default('draft');
            $table->timestamp('published_at')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['status', 'sort_order']);
        });

        Schema::create('project_images', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('path');
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('project_plots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('number', 20);
            $table->decimal('area', 10, 2)->nullable();
            $table->decimal('price', 14, 2)->nullable();
            $table->string('status', 20)->default('available');
            $table->json('shape')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
            $table->unique(['project_id', 'number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_plots');
        Schema::dropIfExists('project_images');
        Schema::dropIfExists('projects');
    }
};
