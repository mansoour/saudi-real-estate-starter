<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Paying a request by bank or wallet transfer: the account the visitor paid into and their
 * receipt, kept privately for staff to confirm; and a form's full price beside its deposit.
 * A valuation starts with a 50 SAR deposit on a 2,000 SAR price (Admin, Properties, Request forms).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('request_forms', function (Blueprint $table) {
            $table->decimal('payment_total', 12, 2)->nullable()->after('payment_amount');
        });
        Schema::table('property_requests', function (Blueprint $table) {
            $table->decimal('payment_total', 12, 2)->nullable()->after('payment_amount');
            $table->foreignId('payment_account_id')->nullable()->after('payment_reference')->constrained()->nullOnDelete();
            $table->string('receipt_path')->nullable()->after('payment_account_id');
            $table->string('receipt_type', 100)->nullable()->after('receipt_path');
            $table->timestamp('receipt_uploaded_at')->nullable()->after('receipt_type');
            $table->string('receipt_note', 300)->nullable()->after('receipt_uploaded_at');
        });

        DB::table('request_forms')->where('key', 'valuation')->where('payment_mode', 'none')
            ->update(['payment_mode' => 'deposit', 'payment_amount' => 50, 'payment_total' => 2000, 'updated_at' => now()]);
        Cache::forget('request_forms.v1');
        Cache::forget('request_forms.v2');
    }

    public function down(): void
    {
        Schema::table('property_requests', function (Blueprint $table) {
            $table->dropConstrainedForeignId('payment_account_id');
            $table->dropColumn(['payment_total', 'receipt_path', 'receipt_type', 'receipt_uploaded_at', 'receipt_note']);
        });
        Schema::table('request_forms', function (Blueprint $table) {
            $table->dropColumn('payment_total');
        });
    }
};
