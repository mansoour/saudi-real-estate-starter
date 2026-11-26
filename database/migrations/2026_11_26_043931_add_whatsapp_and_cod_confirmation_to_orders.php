<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Orders on WhatsApp: whether the customer asked for their order updates there (checkout's
 * box), and, for cash on delivery, the confirmation asked of them before it is prepared
 * (sent, confirmed, declined, or failed when WhatsApp refused it).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->boolean('whatsapp_updates')->default(false)->after('customer_phone');
            $table->string('cod_confirmation', 12)->nullable()->after('payment_method');
            $table->dateTime('cod_confirmed_at')->nullable()->after('cod_confirmation');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn(['whatsapp_updates', 'cod_confirmation', 'cod_confirmed_at']);
        });
    }
};
