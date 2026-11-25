<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Settings (non-secret values that differ from the defaults), encrypted integration keys (ADR-013), email templates and staff alert choices.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('settings', function (Blueprint $table) {
            $table->string('key', 100);
            $table->json('value')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->primary(['key']);
        });

        Schema::create('integration_secrets', function (Blueprint $table) {
            $table->id();
            $table->string('key', 64);
            $table->text('value');
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique('key');
        });

        Schema::create('email_templates', function (Blueprint $table) {
            $table->id();
            $table->string('key', 60);
            $table->json('content')->nullable();
            $table->boolean('is_enabled')->default(true);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique('key');
        });

        Schema::create('staff_alert_settings', function (Blueprint $table) {
            $table->string('type', 60);
            $table->boolean('is_enabled')->default(true);
            $table->json('roles');
            $table->boolean('in_app')->default(true);
            $table->boolean('email')->default(false);
            $table->boolean('telegram')->default(false);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->primary(['type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_alert_settings');
        Schema::dropIfExists('email_templates');
        Schema::dropIfExists('integration_secrets');
        Schema::dropIfExists('settings');
    }
};
