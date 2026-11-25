<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Telegram bots, their channels and groups, posts and broadcasts, auto-replies, and the people who write on every chat channel with their messages (ADR-015, ADR-016).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('telegram_bots', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('username', 64)->nullable();
            $table->unsignedBigInteger('telegram_id')->nullable();
            $table->text('token');
            $table->string('webhook_secret', 64);
            $table->boolean('is_active')->default(true);
            $table->boolean('serves_members')->default(false);
            $table->timestamp('webhook_set_at')->nullable();
            $table->text('last_error')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('telegram_chats', function (Blueprint $table) {
            $table->id();
            $table->foreignId('telegram_bot_id')->constrained()->cascadeOnDelete();
            $table->bigInteger('chat_id');
            $table->string('type', 20);
            $table->string('title')->nullable();
            $table->string('username', 64)->nullable();
            $table->unsignedInteger('member_count')->nullable();
            $table->string('status', 20)->default('pending');
            $table->string('language', 10)->default('ar');
            $table->json('events')->nullable();
            $table->boolean('requires_approval')->default(false);
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();
            $table->unique(['telegram_bot_id', 'chat_id']);
        });

        Schema::create('telegram_broadcasts', function (Blueprint $table) {
            $table->id();
            $table->text('text_ar')->nullable();
            $table->text('text_en')->nullable();
            $table->string('button_label_ar', 64)->nullable();
            $table->string('button_label_en', 64)->nullable();
            $table->string('button_url', 500)->nullable();
            $table->json('chat_ids');
            $table->string('status', 20)->default('scheduled');
            $table->timestamp('send_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('telegram_posts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('telegram_chat_id')->constrained()->cascadeOnDelete();
            $table->foreignId('telegram_broadcast_id')->nullable()->constrained()->nullOnDelete();
            $table->string('event', 40);
            $table->string('subject_type')->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->string('dedupe_key', 191)->nullable();
            $table->text('text');
            $table->string('button_label', 64)->nullable();
            $table->string('button_url', 500)->nullable();
            $table->string('image_path')->nullable();
            $table->string('status', 20);
            $table->dateTime('scheduled_at')->nullable();
            $table->unsignedBigInteger('message_id')->nullable();
            $table->text('error')->nullable();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'created_at']);
            $table->index(['status', 'scheduled_at']);
            $table->index(['subject_type', 'subject_id']);
            $table->unique(['telegram_chat_id', 'dedupe_key']);
        });

        Schema::create('telegram_auto_replies', function (Blueprint $table) {
            $table->id();
            $table->string('command', 32)->nullable();
            $table->string('description_ar', 60)->nullable();
            $table->string('description_en', 60)->nullable();
            $table->json('keywords')->nullable();
            $table->text('reply_ar');
            $table->text('reply_en')->nullable();
            $table->string('button_label_ar', 64)->nullable();
            $table->string('button_label_en', 64)->nullable();
            $table->string('button_url', 500)->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('hits')->default(0);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique('command');
        });

        Schema::create('chat_contacts', function (Blueprint $table) {
            $table->id();
            $table->string('channel', 20)->default('telegram');
            $table->foreignId('telegram_bot_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('external_id', 64);
            $table->string('username', 64)->nullable();
            $table->string('first_name', 128)->nullable();
            $table->string('last_name', 128)->nullable();
            $table->string('phone', 32)->nullable();
            $table->string('language_code', 10)->nullable();
            $table->string('locale', 5)->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('linked_at')->nullable();
            $table->timestamp('blocked_at')->nullable();
            $table->timestamp('muted_at')->nullable();
            // One of the team (the owner's own WhatsApp, a staff member's Telegram): kept in the chat, alerts nobody, no AI answer.
            $table->boolean('is_team')->default(false);
            $table->timestamp('inbox_read_at')->nullable();
            $table->timestamp('ai_paused_until')->nullable();
            $table->text('bot_flow')->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamps();
            $table->index(['channel', 'last_seen_at']);
            $table->unique(['channel', 'external_id', 'telegram_bot_id'], 'chat_contacts_channel_unique');
        });

        Schema::create('chat_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('chat_contact_id')->constrained()->cascadeOnDelete();
            $table->foreignId('about_chat_contact_id')->nullable()->constrained('chat_contacts')->nullOnDelete();
            $table->string('external_id', 128)->nullable();
            $table->string('direction', 3);
            $table->string('kind', 20);
            $table->text('body');
            // A file the person sent (picture, audio, video, document), on the private uploads disk (App\Services\Chats\ChatMedia).
            $table->string('media_path')->nullable();
            $table->foreignId('staff_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('flagged_at')->nullable();
            $table->foreignId('flagged_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('knowledge_question_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('confidence', 4, 3)->nullable();
            $table->json('sources')->nullable();
            $table->string('feedback', 4)->nullable();
            $table->unsignedInteger('took_ms')->nullable();
            $table->timestamps();
            $table->index(['chat_contact_id', 'external_id']);
            $table->index('created_at', 'telegram_messages_created_at_index');
            $table->index(['kind', 'created_at'], 'telegram_messages_kind_created_at_index');
            $table->index(['chat_contact_id', 'id'], 'telegram_messages_telegram_user_id_id_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chat_messages');
        Schema::dropIfExists('chat_contacts');
        Schema::dropIfExists('telegram_auto_replies');
        Schema::dropIfExists('telegram_posts');
        Schema::dropIfExists('telegram_broadcasts');
        Schema::dropIfExists('telegram_chats');
        Schema::dropIfExists('telegram_bots');
    }
};
