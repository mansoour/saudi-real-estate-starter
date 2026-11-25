<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The community forums (ADR-014): categories, threads, posts, votes, followers, attachments, reports, and questions from the Telegram bot.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('forum_categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('parent_id')->nullable()->constrained('forum_categories')->restrictOnDelete();
            $table->string('slug', 80);
            $table->json('title');
            $table->json('description')->nullable();
            $table->string('icon', 40)->nullable();
            $table->string('image_path')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_locked')->default(false);
            $table->string('view_access', 10)->default('public');
            $table->json('view_roles')->nullable();
            $table->string('post_access', 10)->default('members');
            $table->json('post_roles')->nullable();
            $table->string('prefix_type', 10)->nullable();
            $table->json('prefixes')->nullable();
            $table->boolean('prefix_required')->default(false);
            $table->unsignedInteger('threads_count')->default(0);
            $table->unsignedInteger('posts_count')->default(0);
            $table->timestamp('last_post_at')->nullable();
            $table->unsignedBigInteger('last_thread_id')->nullable();
            $table->timestamps();
            $table->unique('slug');
        });

        Schema::create('forum_threads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id')->constrained('forum_categories')->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('title', 150);
            $table->string('prefix', 40)->nullable();
            $table->string('slug', 160);
            $table->boolean('is_pinned')->default(false);
            $table->boolean('is_locked')->default(false);
            $table->unsignedBigInteger('accepted_post_id')->nullable();
            $table->unsignedInteger('views_count')->default(0);
            $table->unsignedInteger('replies_count')->default(0);
            $table->timestamp('last_post_at')->nullable();
            $table->foreignId('last_post_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->softDeletes();
            $table->timestamps();
            $table->index(['category_id', 'is_pinned', 'last_post_at']);
        });

        Schema::create('forum_posts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('thread_id')->constrained('forum_threads')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->text('body');
            $table->boolean('is_first')->default(false);
            $table->unsignedInteger('helpful_count')->default(0);
            $table->timestamp('edited_at')->nullable();
            $table->foreignId('edited_by')->nullable()->constrained('users')->nullOnDelete();
            $table->softDeletes();
            $table->timestamps();
            $table->index(['thread_id', 'created_at']);
            $table->index(['user_id', 'created_at']);
        });

        Schema::create('forum_post_votes', function (Blueprint $table) {
            $table->foreignId('post_id')->constrained('forum_posts')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamp('created_at')->nullable();
            $table->primary(['post_id', 'user_id']);
        });

        Schema::create('forum_thread_followers', function (Blueprint $table) {
            $table->foreignId('thread_id')->constrained('forum_threads')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->primary(['thread_id', 'user_id']);
        });

        Schema::create('forum_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('post_id')->constrained('forum_posts')->cascadeOnDelete();
            $table->string('path');
            $table->string('mime', 40);
            $table->unsignedInteger('size');
            $table->unsignedSmallInteger('width')->nullable();
            $table->unsignedSmallInteger('height')->nullable();
            $table->timestamps();
        });

        Schema::create('forum_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('post_id')->nullable()->constrained('forum_posts')->cascadeOnDelete();
            $table->foreignId('comment_id')->nullable()->constrained('member_profile_comments')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('reason', 20);
            $table->string('note', 500)->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('resolution', 20)->nullable();
            $table->timestamps();
        });

        // A chat question's way to the forums (App\Services\Community\ChatQuestions): in review,
        // published or left out, with the wording, section and answer staff chose.
        Schema::table('knowledge_questions', function (Blueprint $table) {
            $table->string('forum_status', 12)->nullable()->index();
            $table->text('forum_question')->nullable();
            $table->string('forum_title', 150)->nullable();
            $table->foreignId('forum_category_id')->nullable()->constrained('forum_categories')->nullOnDelete();
            $table->string('forum_prefix', 40)->nullable();
            $table->boolean('forum_with_answer')->default(false);
            $table->text('forum_answer')->nullable();
            $table->foreignId('forum_thread_id')->nullable()->constrained('forum_threads')->nullOnDelete();
            $table->foreignId('forum_decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('forum_decided_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('knowledge_questions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('forum_category_id');
            $table->dropConstrainedForeignId('forum_thread_id');
            $table->dropConstrainedForeignId('forum_decided_by');
            $table->dropIndex(['forum_status']);
            $table->dropColumn(['forum_status', 'forum_question', 'forum_title', 'forum_prefix', 'forum_with_answer', 'forum_answer', 'forum_decided_at']);
        });
        Schema::dropIfExists('forum_reports');
        Schema::dropIfExists('forum_attachments');
        Schema::dropIfExists('forum_thread_followers');
        Schema::dropIfExists('forum_post_votes');
        Schema::dropIfExists('forum_posts');
        Schema::dropIfExists('forum_threads');
        Schema::dropIfExists('forum_categories');
    }
};
