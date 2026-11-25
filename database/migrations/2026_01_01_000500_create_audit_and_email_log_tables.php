<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The audit log and the history of sent emails.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 100);
            $table->string('target_type', 100)->nullable();
            $table->string('target_id', 64)->nullable();
            $table->string('result', 20)->default('success');
            $table->json('metadata')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index('action');
            $table->index(['target_type', 'target_id']);
        });

        Schema::create('email_logs', function (Blueprint $table) {
            $table->id();
            $table->string('provider_id')->nullable();
            $table->string('mailer', 32);
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->text('to');
            $table->string('subject')->nullable();
            $table->string('kind')->nullable();
            $table->string('status', 32)->default('sent');
            $table->json('events')->nullable();
            $table->string('error')->nullable();
            $table->timestamp('sent_at')->useCurrent();
            $table->timestamp('last_event_at')->nullable();
            $table->timestamps();
            $table->unique('provider_id');
            $table->index('sent_at');
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('email_logs');
        Schema::dropIfExists('audit_logs');
    }
};
