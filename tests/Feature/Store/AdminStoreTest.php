<?php

namespace Tests\Feature\Store;

use App\Models\Order;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\ActsAsStaff;
use Tests\TestCase;

class AdminStoreTest extends TestCase
{
    use ActsAsStaff, RefreshDatabase;

    public function test_staff_create_a_product_with_options_that_become_variants(): void
    {
        $owner = $this->staff('owner');
        $this->actingAsStaff($owner)->post(route('admin.store.products.store'), [
            'type' => 'physical', 'status' => 'active', 'name' => ['en' => 'Fixture mug', 'ar' => 'كوب'], 'price' => 30, 'track_stock' => 1, 'stock' => 12, 'is_taxable' => 1,
        ])->assertRedirect();
        $product = Product::query()->sole();
        $this->assertSame('fixture-mug', $product->slug);
        $this->assertDatabaseHas('stock_movements', ['product_id' => $product->id, 'change' => 12, 'reason' => 'restock']);

        $this->actingAsStaff($owner)->put(route('admin.store.products.options', $product), ['options' => [
            ['name' => ['en' => 'Colour', 'ar' => 'اللون'], 'values' => ['en' => "White\nBlack", 'ar' => "أبيض\nأسود"]],
            ['name' => ['en' => 'Size', 'ar' => 'المقاس'], 'values' => ['en' => "Small\nLarge", 'ar' => "صغير\nكبير"]],
        ]])->assertRedirect();
        $this->assertSame(4, $product->variants()->count());
        $this->assertSame('White · Small', $product->variants()->first()->name('en'));

        $this->actingAsStaff($owner)->get(route('admin.store.products.edit', $product))->assertOk()->assertSee('data-test="product-variants"', false);
        $this->get($product->url())->assertOk()->assertSee('White');
    }

    public function test_fulfilment_staff_ship_orders_but_cannot_refund_them(): void
    {
        Notification::fake();
        $order = Order::factory()->create(['requires_shipping' => true, 'shipping_address' => ['country' => 'SA', 'city' => 'Riyadh', 'street' => '1 Fixture St']]);
        $item = $order->items()->create(['type' => 'physical', 'name' => ['en' => 'Fixture item'], 'unit_price' => 100, 'quantity' => 1, 'total' => 100]);
        $fulfilment = $this->staff('fulfilment');

        $this->actingAsStaff($fulfilment)->get(route('admin.store.orders.show', $order))->assertOk()->assertSee('data-test="ship-form"', false)->assertDontSee('data-test="refund-panel"', false);
        $this->actingAsStaff($fulfilment)->post(route('admin.store.orders.ship', $order), ['items' => [$item->id => 1], 'carrier_name' => 'Fixture Express', 'tracking_number' => 'FX1'])->assertSessionHas('status', 'shipped');
        $this->assertSame(Order::SHIPPED, $order->refresh()->status);

        $this->actingAsStaff($fulfilment)->post(route('admin.store.orders.refund', $order), ['amount' => 10, 'note' => 'Fixture'])->assertForbidden();
        $this->actingAsStaff($this->staff('owner'))->post(route('admin.store.orders.refund', $order), ['amount' => 100, 'note' => 'Fixture refund', 'restock' => 0])->assertSessionHas('status', 'refunded');
        $this->assertSame('refunded', $order->refresh()->payment_status);
    }
}
