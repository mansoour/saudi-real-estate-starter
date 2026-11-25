<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The support inbox: conversations, messages, attachments, contact aliases and saved replies.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('support_conversations', function (Blueprint $table) {
            $table->id();
            $table->string('token', 32);
            $table->string('subject');
            $table->string('email', 190);
            $table->string('name', 120)->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('topic', 40)->nullable();
            $table->string('channel', 10);
            $table->string('mailbox', 190)->nullable();
            $table->string('status', 10)->default('open');
            $table->boolean('is_priority')->default(false);
            $table->boolean('is_unread')->default(true);
            $table->boolean('is_spam')->default(false);
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->string('locale', 10)->nullable();
            $table->timestamp('last_message_at')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index('email');
            $table->index(['status', 'last_message_at']);
            $table->unique('token');
        });

        Schema::create('support_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id')->constrained('support_conversations')->cascadeOnDelete();
            $table->string('direction', 5);
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('from_email', 190)->nullable();
            $table->string('from_name', 120)->nullable();
            $table->json('to')->nullable();
            $table->json('cc')->nullable();
            $table->string('subject')->nullable();
            $table->longText('body_text');
            $table->longText('body_html')->nullable();
            $table->string('message_id')->nullable();
            $table->string('in_reply_to')->nullable();
            $table->text('references')->nullable();
            $table->string('resend_id', 64)->nullable();
            $table->foreignId('email_log_id')->nullable()->constrained()->nullOnDelete();
            $table->json('authentication')->nullable();
            $table->timestamps();
            $table->index('message_id');
            $table->unique('resend_id');
        });

        Schema::create('support_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('message_id')->constrained('support_messages')->cascadeOnDelete();
            $table->string('filename');
            $table->string('content_type', 120);
            $table->unsignedBigInteger('size');
            $table->string('path');
            $table->timestamps();
        });

        Schema::create('support_contact_aliases', function (Blueprint $table) {
            $table->id();
            $table->string('email', 190);
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique('email');
        });

        Schema::create('support_saved_replies', function (Blueprint $table) {
            $table->id();
            $table->string('title', 120);
            $table->text('body');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('support_saved_replies');
        Schema::dropIfExists('support_contact_aliases');
        Schema::dropIfExists('support_attachments');
        Schema::dropIfExists('support_messages');
        Schema::dropIfExists('support_conversations');
    }
};
