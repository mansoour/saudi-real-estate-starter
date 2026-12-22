<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

/**
 * The shop and its online payments are gone: Teezaar takes payments only for requests and owner
 * listings, by bank or wallet transfer (property_requests and payment_accounts stay). This drops
 * the catalog, carts, orders, shipping, coupons, digital deliveries, saved addresses and the
 * online payments. Partner commissions keep their rows, without the link to a payment.
 */
return new class extends Migration
{
    private const TABLES = [
        'wishlist_items', 'product_reviews', 'stock_movements', 'order_requests', 'download_grants', 'license_keys', 'shipments',
        'order_events', 'order_items', 'cart_items', 'carts', 'coupons', 'shipping_methods', 'shipping_zones', 'store_carriers',
        'product_files', 'product_variants', 'product_option_values', 'product_options', 'product_images', 'products',
        'store_brands', 'store_categories', 'customer_addresses', 'payments', 'orders',
    ];

    public function up(): void
    {
        $paymentLink = Schema::hasTable('partner_commissions')
            && collect(Schema::getForeignKeys('partner_commissions'))->contains(fn (array $key) => $key['columns'] === ['payment_id']);
        if ($paymentLink) {
            Schema::table('partner_commissions', function (Blueprint $table) {
                $table->dropForeign(['payment_id']);
            });
        }

        Schema::disableForeignKeyConstraints();
        foreach (self::TABLES as $table) {
            Schema::dropIfExists($table);
        }
        Schema::enableForeignKeyConstraints();

        // The shop's staff roles and permissions (spatie/laravel-permission).
        if (Schema::hasTable('roles') && Schema::hasTable('permissions')) {
            DB::table('roles')->whereIn('name', ['store_manager', 'fulfilment'])->delete();
            DB::table('permissions')->where('name', 'like', 'store.%')->delete();
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        }

        // The shop's staff alerts, and the shop roles in the others.
        if (Schema::hasTable('staff_alert_settings')) {
            DB::table('staff_alert_settings')->whereIn('type', ['staff_new_order', 'staff_order_paid_late', 'staff_manual_delivery', 'staff_order_request', 'staff_low_stock', 'staff_product_review', 'staff_payment_receipt'])->delete();
            foreach (DB::table('staff_alert_settings')->get(['type', 'roles']) as $alert) {
                $roles = array_values(array_diff((array) json_decode((string) $alert->roles, true), ['store_manager', 'fulfilment']));
                DB::table('staff_alert_settings')->where('type', $alert->type)->update(['roles' => json_encode($roles)]);
            }
            DB::table('staff_alert_settings')->insertOrIgnore([
                'type' => 'staff_request_receipt', 'is_enabled' => true, 'roles' => json_encode(['owner', 'property_manager', 'billing']), 'in_app' => true, 'email' => true, 'telegram' => false,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        DB::table('settings')->where('key', 'like', 'store.%')->orWhere('key', 'like', 'payments.%')
            ->orWhere('key', 'like', 'paymob.%')->orWhere('key', 'like', 'tabby.%')->orWhere('key', 'like', 'tamara.%')->delete();
    }

    public function down(): void
    {
        // The shop is not coming back by rolling back; restore it from version control if ever needed.
    }
};
