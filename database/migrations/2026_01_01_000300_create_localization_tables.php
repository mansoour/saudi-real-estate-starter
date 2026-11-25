<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Languages, missing translation keys and the admin translation workflow (drafts and published versions).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('locales', function (Blueprint $table) {
            $table->string('code', 12);
            $table->string('name', 64);
            $table->string('native_name', 64);
            $table->string('direction', 3)->default('ltr');
            $table->unsignedTinyInteger('plural_forms')->default(2);
            $table->boolean('is_active')->default(false);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
            $table->primary(['code']);
        });

        Schema::create('missing_translations', function (Blueprint $table) {
            $table->id();
            $table->string('locale', 12);
            $table->string('key', 191);
            $table->unsignedInteger('occurrences')->default(1);
            $table->timestamp('first_seen_at')->useCurrent();
            $table->timestamp('last_seen_at')->useCurrent();
            $table->unique(['locale', 'key']);
        });

        Schema::create('translation_drafts', function (Blueprint $table) {
            $table->id();
            $table->string('locale', 12);
            $table->string('group', 64);
            $table->string('key', 191);
            $table->text('value');
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['locale', 'group', 'key']);
            $table->foreign('locale')->references('code')->on('locales')->cascadeOnDelete();
        });

        Schema::create('translation_publications', function (Blueprint $table) {
            $table->id();
            $table->string('locale', 12);
            $table->unsignedInteger('version');
            $table->json('lines');
            $table->unsignedInteger('change_count')->default(0);
            $table->unsignedInteger('restored_from_version')->nullable();
            $table->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['locale', 'version']);
            $table->foreign('locale')->references('code')->on('locales')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('translation_publications');
        Schema::dropIfExists('translation_drafts');
        Schema::dropIfExists('missing_translations');
        Schema::dropIfExists('locales');
    }
};
