<?php

namespace Tests\Feature\Store;

use App\Billing\Payments\PaymentSync;
use App\Models\Cart;
use App\Models\LicenseKey;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentAccount;
use App\Models\Product;
use App\Models\ShippingMethod;
use App\Models\ShippingZone;
use App\Models\User;
use App\Store\Cart\CartService;
use App\Store\Checkout\OrderPlacement;
use App\Store\Orders\OrderManager;
use App\Store\StoreException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class OrderLifecycleTest extends TestCase
{
    use RefreshDatabase;

    private ShippingMethod $method;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $zone = ShippingZone::query()->create(['name' => ['en' => 'Saudi Arabia'], 'countries' => ['SA']]);
        $this->method = $zone->methods()->create(['name' => ['en' => 'Standard'], 'rate_type' => 'flat', 'price' => 20, 'cod_allowed' => true, 'cod_fee' => 0]);
    }

    public function test_a_cash_on_delivery_order_takes_stock_includes_tax_and_empties_the_cart(): void
    {
        $product = Product::factory()->create(['price' => 100, 'stock' => 5]);
        $cart = $this->cartWith($product, 2);

        $order = $this->place($cart, 'cod');

        $this->assertSame(Order::PROCESSING, $order->status);
        $this->assertSame('cod', $order->payment_status);
        $this->assertSame(3, $product->refresh()->stock);
        // 200 of items + 20 shipping, prices include 15% tax: the tax is 220 × 15 / 115.
        $this->assertSame('220.00', $order->total);
        $this->assertSame('28.70', $order->tax_amount);
        $this->assertSame(0, $cart->items()->count());
        $this->assertDatabaseHas('stock_movements', ['product_id' => $product->id, 'change' => -2, 'stock_after' => 3, 'reason' => 'order', 'order_id' => $order->id]);
    }

    public function test_an_order_is_refused_when_fewer_are_left_than_in_the_cart(): void
    {
        $product = Product::factory()->create(['stock' => 3]);
        $cart = $this->cartWith($product, 3);
        $product->update(['stock' => 1]);

        try {
            $this->place($cart, 'cod');
            $this->fail('The order should have been refused.');
        } catch (StoreException $exception) {
            $this->assertSame('only_left', $exception->reason);
        }
        $this->assertSame(0, Order::query()->count());
        $this->assertSame(1, $product->refresh()->stock);
    }

    public function test_a_confirmed_transfer_pays_the_order_and_delivers_its_license_keys(): void
    {
        PaymentAccount::query()->create(['kind' => 'bank', 'provider' => 'fictional_bank', 'account_name' => 'Fictional Store LLC', 'iban' => 'SA0000000000000000000000']);
        $product = Product::factory()->digital('keys')->create(['price' => 50]);
        foreach (['KEY-ONE-1111', 'KEY-TWO-2222', 'KEY-THREE-3333'] as $code) {
            LicenseKey::query()->create(['product_id' => $product->id, 'code' => $code, 'code_hash' => LicenseKey::hash($code)]);
        }
        $order = $this->place($this->cartWith($product, 2), 'transfer');

        $this->assertSame(Order::PENDING, $order->status);
        $payment = $order->payments()->firstOrFail();
        $this->assertSame(Payment::TRANSFER, $payment->provider);

        // Staff confirm the receipt: the same step as a plan's transfer.
        app(PaymentSync::class)->activate($payment);

        $order->refresh();
        $this->assertSame('paid', $order->payment_status);
        $this->assertSame(Order::COMPLETED, $order->status);
        $item = $order->items()->firstOrFail();
        $this->assertNotNull($item->delivered_at);
        $this->assertSame(2, $item->licenseKeys()->count());
        $this->assertSame(1, LicenseKey::query()->whereNull('order_item_id')->count());
    }

    public function test_an_order_unpaid_past_its_time_lapses_and_gives_its_stock_back(): void
    {
        PaymentAccount::query()->create(['kind' => 'bank', 'provider' => 'fictional_bank', 'account_name' => 'Fictional Store LLC', 'iban' => 'SA0000000000000000000000']);
        $product = Product::factory()->create(['stock' => 4]);
        $order = $this->place($this->cartWith($product, 3), 'transfer');
        $this->assertSame(1, $product->refresh()->stock);

        app(OrderManager::class)->lapse($order);

        $this->assertSame(Order::CANCELLED, $order->refresh()->status);
        $this->assertSame(4, $product->refresh()->stock);
        $this->assertSame(Payment::CANCELLED, $order->payments()->first()->status);
    }

    public function test_a_partial_refund_puts_returned_items_back_in_stock(): void
    {
        $staff = User::factory()->create();
        $product = Product::factory()->create(['price' => 100, 'stock' => 5]);
        $order = $this->place($this->cartWith($product, 2), 'cod');
        $manager = app(OrderManager::class);
        $manager->markPaid($order, null, $staff);
        $item = $order->items()->firstOrFail();
        $manager->ship($order->refresh(), [$item->id => 2], null, 'Fictional Express', 'FX1', null, $staff, notify: false);

        $manager->refund($order->refresh(), 100, [$item->id => 1], 'One returned', $staff);

        $order->refresh();
        $this->assertSame('partially_refunded', $order->payment_status);
        $this->assertSame('100.00', $order->refunded_amount);
        $this->assertSame(4, $product->refresh()->stock);
    }

    private function cartWith(Product $product, int $quantity): Cart
    {
        $cart = Cart::query()->create(['token' => str_repeat('a', 40)]);
        app(CartService::class)->add($cart, $product, null, $quantity);

        return $cart;
    }

    private function place(Cart $cart, string $method): Order
    {
        return app(OrderPlacement::class)->place($cart, [
            'name' => 'Fictional Customer',
            'email' => 'Customer@Example.test',
            'phone' => '+966500000001',
            'address' => ['country' => 'SA', 'city' => 'Riyadh', 'street' => '1 Fictional Street'],
            'shipping_method_id' => $this->method->id,
            'payment_method' => $method,
        ], null);
    }
}
