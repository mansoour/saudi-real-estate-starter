<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Plans, the features they include, subscriptions and usage, extra-use packs, payments (Tuwaiq Pay, bank and wallet transfer), promo codes, the partner program and refund requests.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plans', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40);
            $table->json('name');
            $table->json('description')->nullable();
            $table->boolean('is_free')->default(false);
            $table->json('prices')->nullable();
            $table->json('discount')->nullable();
            $table->char('currency', 3)->default('SAR');
            $table->boolean('is_default')->default(false);
            $table->boolean('is_public')->default(true);
            $table->boolean('on_sale')->default(false);
            $table->boolean('is_featured')->default(false);
            // Days of the free trial a member may start from the plan's card (0: none).
            $table->unsignedSmallInteger('trial_days')->default(0);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
            $table->unique('code');
        });

        Schema::create('features', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40);
            $table->json('name');
            $table->json('description')->nullable();
            $table->boolean('is_enabled')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->decimal('extra_use_price', 8, 2)->nullable();
            $table->timestamps();
            $table->unique('code');
        });

        Schema::create('feature_plan', function (Blueprint $table) {
            $table->foreignId('plan_id')->constrained()->cascadeOnDelete();
            $table->foreignId('feature_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('allowance')->nullable();
            $table->primary(['plan_id', 'feature_id']);
        });

        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('plan_id')->constrained()->restrictOnDelete();
            $table->string('status', 20)->default('active');
            $table->string('source', 20)->default('manual');
            $table->string('billing_period', 16)->nullable();
            $table->unsignedBigInteger('payment_id')->nullable();
            $table->boolean('auto_renew')->default(false);
            $table->dateTime('starts_at');
            $table->dateTime('ends_at')->nullable();
            $table->dateTime('renewal_reminded_at')->nullable();
            $table->dateTime('cancelled_at')->nullable();
            // An upgrade: the plan it replaced and the time left on it, added to this one's end (given back on a refund).
            $table->unsignedBigInteger('replaced_subscription_id')->nullable();
            $table->unsignedInteger('carried_seconds')->default(0);
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['plan_id', 'status']);
            $table->index(['user_id', 'status', 'ends_at']);
        });

        Schema::create('usage_packs', function (Blueprint $table) {
            $table->id();
            $table->string('feature_code', 40);
            $table->unsignedInteger('amount');
            $table->unsignedTinyInteger('discount_percent')->default(0);
            $table->decimal('price', 10, 2);
            $table->char('currency', 3)->default('SAR');
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('payment_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 10);
            $table->string('provider', 20);
            $table->string('label', 80)->nullable();
            $table->string('account_name', 120);
            $table->string('iban', 34)->nullable();
            $table->string('account_number', 40)->nullable();
            $table->string('phone', 20)->nullable();
            $table->json('note')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('partners', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('status', 12)->default('pending');
            $table->string('full_name', 120);
            $table->string('phone', 30);
            $table->text('channels');
            $table->text('plan');
            $table->string('payout_method', 20)->nullable();
            $table->string('bank_name', 120)->nullable();
            $table->string('account_holder', 120)->nullable();
            $table->text('iban')->nullable();
            $table->string('iban_last4', 4)->nullable();
            $table->text('payout_phone')->nullable();
            $table->timestamp('payout_requested_at')->nullable();
            $table->dateTime('terms_accepted_at');
            $table->timestamp('decided_at')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('staff_note')->nullable();
            $table->timestamps();
            $table->unique('user_id');
        });

        Schema::create('promo_codes', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40);
            $table->string('description')->nullable();
            $table->unsignedTinyInteger('discount_percent');
            $table->foreignId('partner_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedTinyInteger('commission_percent')->nullable();
            $table->json('plan_ids')->nullable();
            $table->json('periods')->nullable();
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->unsignedInteger('max_uses')->nullable();
            $table->unsignedInteger('max_uses_per_member')->default(1);
            $table->boolean('first_payment_only')->default(false);
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique('code');
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->string('invoice_number', 20)->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('plan_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('usage_pack_id')->nullable()->constrained()->nullOnDelete();
            $table->json('pack_items')->nullable();
            $table->foreignId('subscription_id')->nullable()->constrained()->nullOnDelete();
            $table->string('provider', 32)->default('tuwaiqpay');
            $table->foreignId('payment_account_id')->nullable()->constrained()->nullOnDelete();
            $table->string('period', 16)->nullable();
            $table->decimal('amount', 10, 2);
            $table->char('currency', 3)->default('SAR');
            $table->unsignedTinyInteger('discount_percent')->nullable();
            $table->foreignId('promo_code_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('original_amount', 10, 2)->nullable();
            $table->decimal('promo_discount', 10, 2)->nullable();
            $table->string('status', 20)->default('pending');
            $table->string('provider_status', 32)->nullable();
            $table->string('transaction_id', 64)->nullable();
            $table->string('merchant_transaction_id', 128)->nullable();
            $table->string('bill_id', 64)->nullable();
            $table->string('payment_link', 500)->nullable();
            $table->string('receipt_path')->nullable();
            $table->string('receipt_type', 60)->nullable();
            $table->timestamp('receipt_uploaded_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_note')->nullable();
            $table->string('payment_method', 32)->nullable();
            $table->string('customer_name')->nullable();
            $table->string('customer_email')->nullable();
            $table->string('customer_mobile', 20)->nullable();
            $table->string('failure_reason')->nullable();
            $table->boolean('is_renewal')->default(false);
            $table->dateTime('expires_at')->nullable();
            $table->dateTime('paid_at')->nullable();
            $table->dateTime('last_checked_at')->nullable();
            $table->dateTime('refunded_at')->nullable();
            $table->text('refund_note')->nullable();
            $table->foreignId('refunded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique('invoice_number');
            $table->unique('merchant_transaction_id');
            $table->index(['status', 'expires_at']);
            $table->unique('transaction_id');
            $table->index(['user_id', 'status']);
        });

        // subscriptions and payments point at each other: this key is added once both exist.
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->foreign('payment_id')->references('id')->on('payments')->nullOnDelete();
        });

        Schema::create('usage_credits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('feature_code', 40);
            $table->unsignedInteger('amount');
            $table->unsignedInteger('used')->default(0);
            $table->foreignId('payment_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('granted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('note', 500)->nullable();
            $table->dateTime('granted_at');
            $table->dateTime('expires_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'feature_code', 'granted_at']);
        });

        Schema::create('feature_usages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('feature_code', 40);
            $table->string('subject_type')->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->char('period', 7)->nullable();
            $table->foreignId('usage_credit_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['subject_type', 'subject_id']);
            $table->index(['user_id', 'feature_code', 'period']);
        });

        Schema::create('checkout_attempts', function (Blueprint $table) {
            $table->id();
            $table->char('token', 32);
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->char('visitor_uuid', 36)->nullable();
            $table->char('visit_uuid', 36)->nullable();
            $table->foreignId('plan_id')->nullable()->constrained()->nullOnDelete();
            $table->string('period', 20)->nullable();
            $table->string('method', 30)->nullable();
            $table->unsignedBigInteger('payment_account_id')->nullable();
            $table->string('promo', 40)->nullable();
            $table->string('mobile', 20)->nullable();
            $table->string('entry', 20)->default('direct');
            $table->string('stage', 20)->default('checkout');
            $table->foreignId('payment_id')->nullable()->constrained()->nullOnDelete();
            $table->json('events');
            $table->dateTime('started_at');
            $table->dateTime('last_seen_at');
            $table->dateTime('completed_at')->nullable();
            $table->unsignedTinyInteger('reminders_sent')->default(0);
            $table->dateTime('last_reminded_at')->nullable();
            $table->string('locale', 10)->nullable();
            $table->index('completed_at');
            $table->index('last_seen_at');
            $table->index('stage');
            $table->index('started_at');
            $table->unique('token');
            $table->index('visitor_uuid');
        });

        Schema::create('partner_payouts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('partner_id')->constrained()->cascadeOnDelete();
            $table->decimal('amount', 10, 2);
            $table->string('currency', 3);
            $table->string('reference', 120);
            $table->text('note')->nullable();
            $table->string('receipt_path')->nullable();
            $table->string('receipt_type', 60)->nullable();
            $table->dateTime('paid_at');
            $table->foreignId('paid_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('partner_commissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('partner_id')->constrained()->cascadeOnDelete();
            $table->foreignId('payment_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('promo_code_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('base_amount', 10, 2);
            $table->unsignedTinyInteger('percent');
            $table->decimal('amount', 10, 2);
            $table->string('currency', 3);
            $table->string('status', 10)->default('earned');
            $table->dateTime('available_at');
            $table->foreignId('payout_id')->nullable()->constrained('partner_payouts')->nullOnDelete();
            $table->string('note')->nullable();
            $table->timestamps();
            $table->index(['partner_id', 'status']);
        });

        Schema::create('cancellation_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subscription_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('payment_id')->nullable()->constrained()->nullOnDelete();
            $table->string('reason', 30);
            $table->text('details')->nullable();
            $table->unsignedSmallInteger('uses_at_request')->nullable();
            $table->string('status', 15)->default('open');
            $table->text('staff_note')->nullable();
            $table->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('handled_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->dropForeign(['payment_id']);
        });
        Schema::dropIfExists('cancellation_requests');
        Schema::dropIfExists('partner_commissions');
        Schema::dropIfExists('partner_payouts');
        Schema::dropIfExists('checkout_attempts');
        Schema::dropIfExists('feature_usages');
        Schema::dropIfExists('usage_credits');
        Schema::dropIfExists('payments');
        Schema::dropIfExists('promo_codes');
        Schema::dropIfExists('partners');
        Schema::dropIfExists('payment_accounts');
        Schema::dropIfExists('usage_packs');
        Schema::dropIfExists('subscriptions');
        Schema::dropIfExists('feature_plan');
        Schema::dropIfExists('features');
        Schema::dropIfExists('plans');
    }
};
