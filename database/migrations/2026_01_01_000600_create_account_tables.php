<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What belongs to an account: linked sign-ins, sign-in devices, the community profile and its comments, onboarding answers, notifications, and the Chrome extension's pairings and removals.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('social_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('provider', 20);
            $table->string('provider_user_id');
            $table->string('email')->nullable();
            $table->timestamps();
            $table->unique(['provider', 'provider_user_id']);
            $table->unique(['user_id', 'provider']);
        });

        Schema::create('sign_in_devices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->char('token_hash', 64);
            $table->string('user_agent')->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamp('last_seen_at')->useCurrent();
            $table->timestamps();
            $table->unique(['user_id', 'token_hash']);
        });

        Schema::create('member_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('username', 30)->nullable();
            $table->string('display_name', 60)->nullable();
            $table->string('avatar_path')->nullable();
            $table->text('bio')->nullable();
            $table->string('headline', 100)->nullable();
            $table->string('company', 150)->nullable();
            $table->string('city', 80)->nullable();
            $table->char('country_code', 2)->nullable();
            $table->string('website_url')->nullable();
            $table->json('social_links')->nullable();
            $table->string('visibility', 10)->default('members');
            $table->boolean('comments_enabled')->default(true);
            $table->timestamps();
            $table->unique('username');
            $table->unique('user_id');
        });

        Schema::create('member_profile_comments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('profile_id')->constrained('member_profiles')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->text('body');
            $table->softDeletes();
            $table->timestamps();
            $table->index(['profile_id', 'created_at']);
        });

        // Follow-up emails sent (App\Notifications\FollowUps): once per member, kind and occasion.
        Schema::create('member_follow_ups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 30);
            $table->string('subject', 60);
            $table->unsignedTinyInteger('sent_count')->default(0);
            $table->timestamp('last_sent_at')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'kind', 'subject']);
        });

        Schema::create('onboarding_states', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->json('answers');
            $table->string('current_step', 30)->default('welcome');
            $table->timestamp('completed_at')->nullable();
            $table->unsignedInteger('revision')->default(1);
            $table->timestamps();
            $table->unique('user_id');
        });

        Schema::create('notifications', function (Blueprint $table) {
            $table->char('id', 36);
            $table->string('type');
            $table->string('notifiable_type');
            $table->unsignedBigInteger('notifiable_id');
            $table->text('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
            $table->index(['notifiable_type', 'notifiable_id']);
            $table->primary(['id']);
        });

        Schema::create('extension_pairings', function (Blueprint $table) {
            $table->char('id', 36);
            $table->string('user_code', 8);
            $table->string('secret_hash', 64);
            $table->string('extension_version', 20)->nullable();
            $table->string('platform', 40)->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('token_id')->nullable()->constrained('personal_access_tokens')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->dateTime('expires_at');
            $table->timestamps();
            $table->index('user_code');
            $table->primary(['id']);
        });

        Schema::create('extension_removal_reasons', function (Blueprint $table) {
            $table->id();
            $table->string('key', 60);
            $table->json('label');
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
            $table->softDeletes();
            $table->unique('key');
        });

        Schema::create('extension_removals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->json('reasons');
            $table->text('comment')->nullable();
            $table->string('version', 20)->nullable();
            $table->string('locale', 5)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('extension_removals');
        Schema::dropIfExists('extension_removal_reasons');
        Schema::dropIfExists('extension_pairings');
        Schema::dropIfExists('notifications');
        Schema::dropIfExists('onboarding_states');
        Schema::dropIfExists('member_follow_ups');
        Schema::dropIfExists('member_profile_comments');
        Schema::dropIfExists('member_profiles');
        Schema::dropIfExists('sign_in_devices');
        Schema::dropIfExists('social_accounts');
    }
};
