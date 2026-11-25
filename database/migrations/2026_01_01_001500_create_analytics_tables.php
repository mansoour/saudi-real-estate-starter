<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Visits and presence: who is on the site now, page visits, the visit analytics (visitors, sessions, page views, the start journey) and campaign links.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('site_presence', function (Blueprint $table) {
            $table->string('session_key', 64);
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('path');
            $table->string('device', 10);
            $table->string('locale', 10)->nullable();
            $table->timestamp('started_at')->useCurrent();
            $table->timestamp('last_seen_at')->useCurrent();
            $table->char('analytics_session', 36)->nullable();
            $table->primary(['session_key']);
            $table->index('last_seen_at');
        });

        Schema::create('site_visits', function (Blueprint $table) {
            $table->date('day');
            $table->unsignedInteger('visits')->default(0);
            $table->unsignedInteger('page_views')->default(0);
            $table->primary(['day']);
        });

        Schema::create('analytics_visitors', function (Blueprint $table) {
            $table->id();
            $table->char('uuid', 36);
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedInteger('sessions')->default(0);
            $table->dateTime('first_seen_at');
            $table->dateTime('last_seen_at');
            $table->index('last_seen_at');
            $table->unique('uuid');
        });

        Schema::create('analytics_sessions', function (Blueprint $table) {
            $table->id();
            $table->char('uuid', 36);
            $table->foreignId('visitor_id')->constrained('analytics_visitors')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->date('day');
            $table->dateTime('started_at');
            $table->dateTime('last_seen_at');
            $table->unsignedInteger('duration')->default(0);
            $table->unsignedSmallInteger('page_views')->default(0);
            $table->string('landing_path')->nullable();
            $table->string('exit_path')->nullable();
            $table->string('source', 20);
            $table->string('referrer_host')->nullable();
            $table->string('referrer')->nullable();
            $table->string('utm_source', 100)->nullable();
            $table->string('utm_medium', 100)->nullable();
            $table->string('utm_campaign', 100)->nullable();
            $table->char('country', 2)->nullable();
            $table->string('device', 10);
            $table->string('browser', 30)->nullable();
            $table->string('os', 30)->nullable();
            $table->string('locale', 10)->nullable();
            $table->string('browser_language', 10)->nullable();
            $table->boolean('returning')->default(false);
            $table->index('country');
            $table->index('day');
            $table->index('device');
            $table->index('referrer_host');
            $table->index('source');
            $table->unique('uuid');
        });

        Schema::create('analytics_page_views', function (Blueprint $table) {
            $table->id();
            $table->foreignId('session_id')->constrained('analytics_sessions')->cascadeOnDelete();
            $table->string('path');
            $table->dateTime('viewed_at');
            $table->unsignedInteger('seconds')->default(0);
            $table->index('viewed_at');
        });

        Schema::create('analytics_journeys', function (Blueprint $table) {
            $table->id();
            $table->foreignId('visitor_id')->constrained('analytics_visitors')->cascadeOnDelete();
            $table->foreignId('session_id')->nullable()->constrained('analytics_sessions')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('journey', 30)->default('start');
            $table->dateTime('started_at');
            $table->dateTime('last_seen_at');
            $table->string('last_step', 40)->nullable();
            $table->json('steps');
            $table->json('answers')->nullable();
            $table->dateTime('completed_at')->nullable();
            $table->char('country', 2)->nullable();
            $table->string('device', 10)->nullable();
            $table->string('locale', 10)->nullable();
            $table->index('last_step');
            $table->index('started_at');
        });

        Schema::create('campaign_links', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 40);
            $table->string('name', 120);
            $table->string('source', 40);
            $table->string('medium', 40);
            $table->string('campaign', 60);
            $table->string('destination', 250)->default('/');
            $table->string('note', 500)->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('clicks')->default(0);
            $table->dateTime('last_clicked_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique('slug');
            $table->index(['source', 'medium', 'campaign']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('campaign_links');
        Schema::dropIfExists('analytics_journeys');
        Schema::dropIfExists('analytics_page_views');
        Schema::dropIfExists('analytics_sessions');
        Schema::dropIfExists('analytics_visitors');
        Schema::dropIfExists('site_visits');
        Schema::dropIfExists('site_presence');
    }
};
