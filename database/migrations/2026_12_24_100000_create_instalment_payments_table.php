<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Paying a request with Tabby or Tamara: one row for each try on the provider's page
 * (App\Billing\Instalments\InstalmentPayments), and the staff alert for a request paid online.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('instalment_payments', function (Blueprint $table) {
            $table->id();
            // Kept when the request is deleted: money may still have to be released at the provider.
            $table->foreignId('property_request_id')->nullable()->constrained()->nullOnDelete();
            $table->string('provider', 16);
            $table->string('status', 16)->default('pending')->index();
            $table->decimal('amount', 12, 2);
            $table->string('currency', 3);
            $table->string('reference', 40)->unique();
            $table->string('token', 40)->unique();
            $table->string('transaction_id', 64)->nullable();
            $table->string('provider_status', 40)->nullable();
            $table->string('failure_reason', 60)->nullable();
            $table->boolean('is_test')->default(false);
            $table->timestamp('last_checked_at')->nullable();
            $table->timestamps();
            $table->index(['provider', 'transaction_id']);
        });

        DB::table('staff_alert_settings')->insertOrIgnore([
            'type' => 'staff_request_paid', 'is_enabled' => true, 'roles' => json_encode(['owner', 'property_manager', 'billing']), 'in_app' => true, 'email' => true, 'telegram' => false,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        Cache::forget('saas.staff_alerts.v1');
    }

    public function down(): void
    {
        DB::table('staff_alert_settings')->where('type', 'staff_request_paid')->delete();
        Cache::forget('saas.staff_alerts.v1');
        Schema::dropIfExists('instalment_payments');
    }
};
