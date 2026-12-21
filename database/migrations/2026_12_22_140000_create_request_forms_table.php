<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * How each request form works (Admin > Properties > Request forms): shown or not, sign-in
 * required, a payment (none, a deposit or the full price) and staff's own questions. And on
 * each request, what it costs and whether it is paid.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('request_forms', function (Blueprint $table) {
            $table->id();
            // wanted, listing, valuation, or property (the viewing / interest box on a property's page).
            $table->string('key', 20)->unique();
            $table->boolean('is_enabled')->default(true);
            $table->boolean('requires_login')->default(false);
            // none, deposit or full.
            $table->string('payment_mode', 10)->default('none');
            $table->decimal('payment_amount', 12, 2)->nullable();
            // Staff's own questions: [{key, label: {en, ar}, type, required, options: [{en, ar}]}].
            $table->json('fields')->nullable();
            $table->timestamps();
        });

        $now = now();
        foreach (['wanted', 'listing', 'valuation', 'property'] as $key) {
            DB::table('request_forms')->insert(['key' => $key, 'created_at' => $now, 'updated_at' => $now]);
        }

        Schema::table('property_requests', function (Blueprint $table) {
            // null (nothing to pay), pending, paid or waived.
            $table->string('payment_status', 10)->nullable()->after('status');
            $table->string('payment_mode', 10)->nullable()->after('payment_status');
            $table->decimal('payment_amount', 12, 2)->nullable()->after('payment_mode');
        });
    }

    public function down(): void
    {
        Schema::table('property_requests', function (Blueprint $table) {
            $table->dropColumn(['payment_status', 'payment_mode', 'payment_amount']);
        });
        Schema::dropIfExists('request_forms');
    }
};
