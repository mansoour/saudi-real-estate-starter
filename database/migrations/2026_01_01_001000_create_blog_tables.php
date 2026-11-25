<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The blog (categories, posts, comments, article ideas) and Studio's social media posts.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('blog_categories', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 60);
            $table->json('name');
            $table->json('description')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_visible')->default(true);
            $table->timestamps();
            $table->unique('slug');
        });

        Schema::create('posts', function (Blueprint $table) {
            $table->id();
            $table->char('locale', 2)->default('en');
            $table->foreignId('translation_of_id')->nullable()->constrained('posts')->nullOnDelete();
            $table->foreignId('category_id')->nullable()->constrained('blog_categories')->nullOnDelete();
            $table->string('slug', 190);
            $table->string('title', 190);
            $table->string('focus_keyword', 120)->nullable();
            $table->json('keywords')->nullable();
            $table->string('meta_title', 70)->nullable();
            $table->string('meta_description', 170)->nullable();
            $table->text('excerpt')->nullable();
            $table->longText('body');
            $table->json('faq')->nullable();
            $table->boolean('allow_comments')->default(true);
            $table->string('cover_path')->nullable();
            $table->string('cover_alt', 190)->nullable();
            $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 12)->default('draft');
            $table->timestamp('published_at')->nullable();
            $table->string('source', 20)->default('manual');
            $table->string('source_key', 120)->nullable();
            $table->char('facts_hash', 64)->nullable();
            $table->unsignedInteger('views')->default(0);
            $table->timestamps();
            $table->index(['category_id', 'status']);
            $table->unique(['locale', 'slug']);
            $table->unique(['locale', 'source', 'source_key']);
            $table->index(['status', 'published_at']);
        });

        Schema::create('blog_comments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('post_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('author_name', 80)->nullable();
            $table->string('author_email')->nullable();
            $table->text('body');
            $table->string('status', 12)->default('pending');
            $table->char('ip_hash', 64)->nullable();
            $table->timestamps();
            $table->index(['post_id', 'status']);
            $table->index(['status', 'created_at']);
        });

        Schema::create('blog_ideas', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 30);
            $table->string('source_type', 80)->nullable();
            $table->unsignedBigInteger('source_id')->nullable();
            $table->string('topic', 120)->nullable();
            $table->string('label');
            $table->text('notes')->nullable();
            $table->string('status', 20)->default('idea');
            $table->foreignId('post_id')->nullable()->constrained()->nullOnDelete();
            $table->dateTime('scheduled_at')->nullable();
            $table->string('error', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index('kind');
            $table->unique(['kind', 'topic']);
            $table->index('status');
        });

        Schema::create('social_posts', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 30);
            $table->string('source_type', 80)->nullable();
            $table->unsignedBigInteger('source_id')->nullable();
            $table->string('label');
            $table->string('template', 40)->nullable();
            $table->string('status', 20)->default('idea');
            $table->text('text_ar')->nullable();
            $table->text('text_en')->nullable();
            $table->json('images')->nullable();
            $table->dateTime('scheduled_at')->nullable();
            $table->json('channels')->nullable();
            $table->string('post_locale', 2)->default('ar');
            $table->json('results')->nullable();
            $table->text('notes')->nullable();
            $table->dateTime('posted_at')->nullable();
            $table->string('posted_url', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index('kind');
            $table->unique(['kind', 'source_type', 'source_id']);
            $table->index('scheduled_at');
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('social_posts');
        Schema::dropIfExists('blog_ideas');
        Schema::dropIfExists('blog_comments');
        Schema::dropIfExists('posts');
        Schema::dropIfExists('blog_categories');
    }
};
