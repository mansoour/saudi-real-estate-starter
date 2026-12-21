<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Features and their usage, payments (online, bank and wallet transfer) and the partner program.
 */
return new class extends Migration
{
    public function up(): void
    {

        Schema::create('features', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40);
            $table->json('name');
            $table->json('description')->nullable();
            $table->boolean('is_enabled')->default(true);
            // Uses each member may make (per month, per day or kept at once, by the feature's meter); null: unlimited.
            $table->unsignedInteger('allowance')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
            $table->unique('code');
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
            // The partner's own code, in their share link (/p/{code}); given when approved.
            $table->string('code', 40)->nullable();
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
            $table->unique('code');
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('provider', 32)->default('tuwaiqpay');
            $table->foreignId('payment_account_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('amount', 10, 2);
            $table->char('currency', 3)->default('SAR');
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
            $table->dateTime('expires_at')->nullable();
            $table->dateTime('paid_at')->nullable();
            $table->dateTime('last_checked_at')->nullable();
            $table->dateTime('refunded_at')->nullable();
            $table->text('refund_note')->nullable();
            $table->foreignId('refunded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique('merchant_transaction_id');
            $table->index(['status', 'expires_at']);
            $table->unique('transaction_id');
            $table->index(['user_id', 'status']);
        });

        Schema::create('feature_usages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('feature_code', 40);
            $table->string('subject_type')->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->char('period', 7)->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['subject_type', 'subject_id']);
            $table->index(['user_id', 'feature_code', 'period']);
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

    }

    public function down(): void
    {
        Schema::dropIfExists('partner_commissions');
        Schema::dropIfExists('partner_payouts');
        Schema::dropIfExists('feature_usages');
        Schema::dropIfExists('payments');
        Schema::dropIfExists('partners');
        Schema::dropIfExists('payment_accounts');
        Schema::dropIfExists('features');
    }
};
