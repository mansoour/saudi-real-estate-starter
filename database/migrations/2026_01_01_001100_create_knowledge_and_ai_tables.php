<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The chat assistants' knowledge base (ADR-016) and the record of every AI call (Admin -> AI costs).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('knowledge_notes', function (Blueprint $table) {
            $table->id();
            $table->string('title_ar');
            $table->string('title_en')->nullable();
            $table->text('body_ar');
            $table->text('body_en')->nullable();
            $table->date('valid_until')->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('knowledge_questions', function (Blueprint $table) {
            $table->id();
            $table->text('question');
            $table->string('locale', 5);
            $table->binary('embedding')->nullable();
            $table->string('status', 20)->default('ai');
            $table->string('kind', 20)->nullable();
            $table->text('last_answer')->nullable();
            $table->text('answer_ar')->nullable();
            $table->text('answer_en')->nullable();
            $table->unsignedInteger('asked_count')->default(1);
            $table->unsignedInteger('down_votes')->default(0);
            // Helpful ratings from every chat.
            $table->unsignedInteger('up_votes')->default(0);
            $table->timestamp('last_asked_at')->nullable();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'last_asked_at']);
        });

        Schema::create('knowledge_chunks', function (Blueprint $table) {
            $table->id();
            $table->string('source_type', 20);
            $table->string('source_key', 64);
            $table->unsignedSmallInteger('position')->default(0);
            $table->string('locale', 5);
            $table->string('title');
            $table->text('body');
            $table->string('url', 500)->nullable();
            $table->char('checksum', 40);
            $table->binary('embedding')->nullable();
            $table->timestamp('embedded_at')->nullable();
            $table->timestamps();
            $table->index('embedded_at');
            $table->unique(['source_type', 'source_key', 'position', 'locale'], 'knowledge_chunks_source_unique');
        });

        Schema::create('ai_calls', function (Blueprint $table) {
            $table->id();
            $table->string('feature', 40);
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('subject_type', 60)->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->string('operation', 16);
            $table->string('model', 100);
            $table->string('model_version', 100)->nullable();
            $table->string('status', 16);
            $table->string('error', 40)->nullable();
            $table->unsignedInteger('input_tokens')->default(0);
            $table->unsignedInteger('output_tokens')->default(0);
            $table->unsignedInteger('thinking_tokens')->default(0);
            $table->boolean('tokens_estimated')->default(false);
            $table->unsignedSmallInteger('searches')->default(0);
            $table->decimal('cost_usd', 12, 6)->nullable();
            $table->unsignedInteger('duration_ms')->default(0);
            $table->timestamp('created_at')->useCurrent();
            $table->index('created_at');
            $table->index('feature');
            $table->index(['subject_type', 'subject_id']);
        });

        Schema::create('ai_page_reads', function (Blueprint $table) {
            $table->id();
            $table->string('day', 10);
            $table->string('assistant', 20);
            $table->string('kind', 10);
            $table->string('path');
            $table->unsignedInteger('hits')->default(0);
            $table->unique(['day', 'assistant', 'kind', 'path']);
            $table->index(['day', 'kind']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_page_reads');
        Schema::dropIfExists('ai_calls');
        Schema::dropIfExists('knowledge_chunks');
        Schema::dropIfExists('knowledge_questions');
        Schema::dropIfExists('knowledge_notes');
    }
};
