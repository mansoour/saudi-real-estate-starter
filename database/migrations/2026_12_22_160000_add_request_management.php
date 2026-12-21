<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Following a request through to the end: what was paid (and its receipt), what was refunded, and
 * a history of everything staff did on it (status, payment, assignment, notes).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('property_requests', function (Blueprint $table) {
            $table->decimal('paid_amount', 12, 2)->nullable()->after('payment_amount');
            $table->string('payment_reference', 120)->nullable()->after('paid_amount');
            $table->timestamp('paid_at')->nullable()->after('payment_reference');
            $table->decimal('refunded_amount', 12, 2)->nullable()->after('paid_at');
            $table->timestamp('refunded_at')->nullable()->after('refunded_amount');
        });

        Schema::create('property_request_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('property_request_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            // created, status, payment, assigned, note.
            $table->string('type', 20);
            $table->json('data')->nullable();
            $table->timestamp('created_at')->nullable();
            $table->index(['property_request_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('property_request_events');
        Schema::table('property_requests', function (Blueprint $table) {
            $table->dropColumn(['paid_amount', 'payment_reference', 'paid_at', 'refunded_amount', 'refunded_at']);
        });
    }
};
