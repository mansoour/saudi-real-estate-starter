<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The store: the catalog (categories, brands, products with pictures, options, variants,
 * digital files and license keys), carts, shipping (zones, methods, carriers), coupons,
 * orders with their items, history, shipments, digital deliveries and requests, product
 * reviews, wishlists and every stock change. Names and descriptions are stored once per
 * language ({"en": "...", "ar": "..."}); an order keeps a copy of what was bought, so later
 * edits to the catalog never change it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('store_categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('parent_id')->nullable()->constrained('store_categories')->nullOnDelete();
            $table->string('slug', 120)->unique();
            $table->json('name');
            $table->json('description')->nullable();
            $table->string('image_path')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('store_brands', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 120)->unique();
            $table->json('name');
            $table->string('logo_path')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('type', 12)->default('physical');
            $table->string('status', 12)->default('draft');
            $table->string('slug', 160)->unique();
            $table->json('name');
            $table->json('summary')->nullable();
            $table->json('description')->nullable();
            $table->foreignId('category_id')->nullable()->constrained('store_categories')->nullOnDelete();
            $table->foreignId('brand_id')->nullable()->constrained('store_brands')->nullOnDelete();
            $table->string('sku', 64)->nullable()->unique();
            $table->decimal('price', 10, 2);
            $table->decimal('compare_at_price', 10, 2)->nullable();
            $table->decimal('cost_price', 10, 2)->nullable();
            $table->boolean('is_taxable')->default(true);
            $table->boolean('track_stock')->default(true);
            $table->integer('stock')->default(0);
            $table->boolean('allow_backorder')->default(false);
            $table->unsignedInteger('low_stock_threshold')->nullable();
            $table->unsignedInteger('weight_grams')->nullable();
            $table->unsignedSmallInteger('max_per_order')->nullable();
            // Digital products: how they reach the customer once paid.
            $table->string('delivery_mode', 12)->nullable();
            $table->json('delivery_text')->nullable();
            $table->unsignedSmallInteger('download_limit')->nullable();
            $table->unsignedSmallInteger('download_days')->nullable();
            $table->boolean('is_featured')->default(false);
            $table->json('seo_title')->nullable();
            $table->json('seo_description')->nullable();
            $table->text('search_text')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->unsignedInteger('sold_count')->default(0);
            $table->decimal('rating_average', 3, 2)->nullable();
            $table->unsignedInteger('rating_count')->default(0);
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'type']);
            $table->index(['category_id', 'status']);
        });

        Schema::create('product_images', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->string('path');
            $table->json('alt')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('product_options', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->json('name');
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('product_option_values', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_option_id')->constrained()->cascadeOnDelete();
            $table->json('value');
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('product_variants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->json('option_value_ids');
            $table->string('sku', 64)->nullable()->unique();
            $table->decimal('price', 10, 2)->nullable();
            $table->decimal('compare_at_price', 10, 2)->nullable();
            $table->integer('stock')->default(0);
            $table->unsignedInteger('weight_grams')->nullable();
            $table->foreignId('product_image_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('product_files', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_variant_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('name', 160);
            $table->string('path');
            $table->unsignedBigInteger('size')->default(0);
            $table->string('mime', 120)->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('store_carriers', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80);
            $table->string('tracking_url', 300)->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('shipping_zones', function (Blueprint $table) {
            $table->id();
            $table->json('name');
            $table->json('countries');
            $table->json('cities')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('shipping_methods', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shipping_zone_id')->constrained()->cascadeOnDelete();
            $table->foreignId('store_carrier_id')->nullable()->constrained()->nullOnDelete();
            $table->json('name');
            $table->json('description')->nullable();
            $table->string('rate_type', 12)->default('flat');
            $table->decimal('price', 10, 2)->default(0);
            $table->decimal('per_kg', 10, 2)->nullable();
            $table->decimal('free_over', 10, 2)->nullable();
            $table->unsignedSmallInteger('min_days')->nullable();
            $table->unsignedSmallInteger('max_days')->nullable();
            $table->boolean('cod_allowed')->default(false);
            $table->decimal('cod_fee', 10, 2)->default(0);
            $table->boolean('is_pickup')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('coupons', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('description')->nullable();
            $table->string('type', 16)->default('percent');
            $table->decimal('value', 10, 2)->default(0);
            $table->decimal('min_subtotal', 10, 2)->nullable();
            $table->decimal('max_discount', 10, 2)->nullable();
            $table->json('product_ids')->nullable();
            $table->json('category_ids')->nullable();
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->unsignedInteger('max_uses')->nullable();
            $table->unsignedInteger('max_uses_per_customer')->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('carts', function (Blueprint $table) {
            $table->id();
            $table->char('token', 40)->unique();
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('coupon_code', 40)->nullable();
            $table->timestamp('reminded_at')->nullable();
            $table->timestamps();
            $table->index('user_id');
        });

        Schema::create('cart_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cart_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_variant_id')->nullable()->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('quantity');
            $table->timestamps();
        });

        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->string('number', 20)->nullable()->unique();
            $table->char('access_token', 40)->unique();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('locale', 8)->default('en');
            $table->string('status', 20)->default('pending');
            $table->string('payment_status', 20)->default('unpaid');
            $table->string('fulfillment_status', 20)->default('unfulfilled');
            $table->string('payment_method', 16);
            $table->string('customer_name', 120);
            $table->string('customer_email');
            $table->string('customer_phone', 20)->nullable();
            $table->json('shipping_address')->nullable();
            $table->foreignId('shipping_method_id')->nullable()->constrained()->nullOnDelete();
            $table->json('shipping_method_name')->nullable();
            $table->decimal('subtotal', 10, 2);
            $table->decimal('discount_amount', 10, 2)->default(0);
            $table->foreignId('coupon_id')->nullable()->constrained()->nullOnDelete();
            $table->string('coupon_code', 40)->nullable();
            $table->decimal('shipping_amount', 10, 2)->default(0);
            $table->decimal('cod_fee', 10, 2)->default(0);
            $table->decimal('tax_percent', 5, 2)->default(0);
            $table->boolean('prices_include_tax')->default(true);
            $table->decimal('tax_amount', 10, 2)->default(0);
            $table->decimal('total', 10, 2);
            $table->decimal('refunded_amount', 10, 2)->default(0);
            $table->char('currency', 3);
            $table->boolean('requires_shipping')->default(false);
            $table->boolean('has_digital')->default(false);
            $table->boolean('stock_reserved')->default(false);
            $table->text('customer_note')->nullable();
            $table->text('staff_note')->nullable();
            $table->string('cancel_reason', 500)->nullable();
            $table->dateTime('expires_at')->nullable();
            $table->dateTime('paid_at')->nullable();
            $table->dateTime('shipped_at')->nullable();
            $table->dateTime('delivered_at')->nullable();
            $table->dateTime('completed_at')->nullable();
            $table->dateTime('cancelled_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'created_at']);
            $table->index(['user_id', 'created_at']);
            $table->index('customer_email');
        });

        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('product_variant_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 12);
            $table->json('name');
            $table->json('variant_name')->nullable();
            $table->string('sku', 64)->nullable();
            $table->decimal('unit_price', 10, 2);
            $table->unsignedSmallInteger('quantity');
            $table->decimal('discount_amount', 10, 2)->default(0);
            $table->decimal('total', 10, 2);
            $table->boolean('is_taxable')->default(true);
            $table->unsignedInteger('weight_grams')->nullable();
            $table->string('delivery_mode', 12)->nullable();
            $table->text('delivery_content')->nullable();
            $table->dateTime('delivered_at')->nullable();
            $table->unsignedSmallInteger('shipped_quantity')->default(0);
            $table->unsignedSmallInteger('refunded_quantity')->default(0);
            $table->timestamps();
        });

        Schema::create('order_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->string('type', 32);
            $table->json('data')->nullable();
            $table->boolean('is_public')->default(false);
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['order_id', 'created_at']);
        });

        Schema::create('shipments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('store_carrier_id')->nullable()->constrained()->nullOnDelete();
            $table->string('carrier_name', 80)->nullable();
            $table->string('tracking_number', 80)->nullable();
            $table->string('tracking_url', 500)->nullable();
            $table->string('status', 16)->default('shipped');
            $table->json('items');
            $table->string('note', 500)->nullable();
            $table->dateTime('shipped_at');
            $table->dateTime('delivered_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('license_keys', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_variant_id')->nullable()->constrained()->cascadeOnDelete();
            $table->text('code');
            $table->char('code_hash', 64);
            $table->foreignId('order_item_id')->nullable()->constrained()->nullOnDelete();
            $table->dateTime('assigned_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['product_id', 'code_hash']);
            $table->index(['product_id', 'order_item_id']);
        });

        Schema::create('download_grants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_file_id')->constrained()->cascadeOnDelete();
            $table->char('token', 48)->unique();
            $table->unsignedSmallInteger('downloads')->default(0);
            $table->unsignedSmallInteger('max_downloads')->nullable();
            $table->dateTime('expires_at')->nullable();
            $table->dateTime('last_downloaded_at')->nullable();
            $table->boolean('is_revoked')->default(false);
            $table->timestamps();
        });

        Schema::create('order_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->string('type', 12);
            $table->string('reason', 40);
            $table->text('details')->nullable();
            $table->json('items')->nullable();
            $table->string('status', 12)->default('open');
            $table->text('staff_note')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('decided_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'created_at']);
        });

        Schema::create('product_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedTinyInteger('rating');
            $table->string('title', 120)->nullable();
            $table->text('body')->nullable();
            $table->string('status', 12)->default('pending');
            $table->text('reply')->nullable();
            $table->timestamps();
            $table->unique(['product_id', 'user_id']);
            $table->index(['product_id', 'status']);
        });

        Schema::create('wishlist_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['user_id', 'product_id']);
        });

        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_variant_id')->nullable()->constrained()->cascadeOnDelete();
            $table->integer('change');
            $table->integer('stock_after');
            $table->string('reason', 20);
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('note', 255)->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['product_id', 'created_at']);
        });

        // An order's payments go through the same gateways and transfer review as plans.
        Schema::table('payments', function (Blueprint $table) {
            $table->foreignId('order_id')->nullable()->after('subscription_id')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('order_id');
        });
        foreach (['stock_movements', 'wishlist_items', 'product_reviews', 'order_requests', 'download_grants', 'license_keys', 'shipments', 'order_events', 'order_items', 'orders',
            'cart_items', 'carts', 'coupons', 'shipping_methods', 'shipping_zones', 'store_carriers', 'product_files', 'product_variants', 'product_option_values',
            'product_options', 'product_images', 'products', 'store_brands', 'store_categories'] as $name) {
            Schema::dropIfExists($name);
        }
    }
};
