<?php

namespace Tests\Feature\Store;

use App\Billing\Payments\PaymentSync;
use App\Models\Cart;
use App\Models\Coupon;
use App\Models\LicenseKey;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentAccount;
use App\Models\Product;
use App\Models\ShippingMethod;
use App\Models\ShippingZone;
use App\Models\User;
use App\Settings\SettingsService;
use App\Store\Cart\CartService;
use App\Store\Checkout\OrderPlacement;
use App\Store\Orders\OrderManager;
use App\Store\Orders\OrderPayments;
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

    public function test_cash_on_delivery_sales_count_once_the_cash_is_collected(): void
    {
        $product = Product::factory()->create(['stock' => 5]);
        $order = $this->place($this->cartWith($product, 2), 'cod');
        $this->assertSame(0, $product->refresh()->sold_count);

        app(OrderManager::class)->markPaid($order, null, User::factory()->create());

        $this->assertSame(2, $product->refresh()->sold_count);
    }

    public function test_refunded_and_cancelled_units_come_off_the_sold_count(): void
    {
        $this->bankAccount();
        $staff = User::factory()->create();
        $product = Product::factory()->create(['stock' => 5]);
        $order = $this->place($this->cartWith($product, 3), 'transfer');
        app(PaymentSync::class)->activate($order->payments()->firstOrFail());
        $this->assertSame(3, $product->refresh()->sold_count);
        $item = $order->items()->firstOrFail();
        $manager = app(OrderManager::class);

        $manager->refund($order->refresh(), 100, [$item->id => 1], 'One returned', $staff);
        $this->assertSame(2, $product->refresh()->sold_count);

        $manager->cancel($order->refresh(), 'Changed their mind', $staff);
        $this->assertSame(0, $product->refresh()->sold_count);
        $this->assertSame(Order::CANCELLED, $order->refresh()->status);
    }

    public function test_a_coupon_used_up_since_it_was_applied_is_refused_when_ordering(): void
    {
        Coupon::query()->create(['code' => 'ONCE', 'type' => 'fixed', 'value' => 10, 'max_uses' => 1]);
        $product = Product::factory()->create(['stock' => 5]);
        $first = $this->cartWith($product, 1);
        $second = $this->cartWith($product, 1, str_repeat('b', 40));
        $first->update(['coupon_code' => 'ONCE']);
        $second->update(['coupon_code' => 'ONCE']);

        $this->assertSame('10.00', $this->place($first, 'cod')->discount_amount);
        try {
            $this->place($second, 'cod');
            $this->fail('The second use should have been refused.');
        } catch (StoreException $exception) {
            $this->assertSame('coupon_used_up', $exception->reason);
        }
        $this->assertSame(1, Order::query()->count());
        $this->assertSame(1, $second->items()->count());
    }

    public function test_a_capped_percent_coupon_is_shared_across_lines_and_tax_is_added_when_prices_exclude_it(): void
    {
        app(SettingsService::class)->update(['store.prices_include_tax' => false], User::factory()->create());
        Coupon::query()->create(['code' => 'TWENTY', 'type' => 'percent', 'value' => 20, 'max_discount' => 50]);
        $cheap = Product::factory()->create(['price' => 100]);
        $dear = Product::factory()->create(['price' => 300]);
        $cart = $this->cartWith($cheap, 1);
        app(CartService::class)->add($cart, $dear, null, 1);
        $cart->update(['coupon_code' => 'TWENTY']);

        $order = $this->place($cart, 'cod');

        // 400 of items, 20% is 80 but capped at 50, shared 1:3; tax 15% on 350 + 20 shipping.
        $this->assertSame('50.00', $order->discount_amount);
        $this->assertSame(['12.50', '37.50'], $order->items()->orderBy('id')->pluck('discount_amount')->all());
        $this->assertSame('55.50', $order->tax_amount);
        $this->assertSame('425.50', $order->total);
    }

    public function test_a_vat_rate_with_decimals_is_charged_exactly(): void
    {
        app(SettingsService::class)->update(['store.tax_percent' => '7.5', 'store.prices_include_tax' => false], User::factory()->create());
        $cart = $this->cartWith(Product::factory()->create(['price' => 100]), 1);

        $order = $this->place($cart, 'cod');

        // 7.5% of 100 of items + 20 shipping.
        $this->assertSame('7.50', $order->tax_percent);
        $this->assertSame('9.00', $order->tax_amount);
        $this->assertSame('129.00', $order->total);
    }

    public function test_a_free_shipping_coupon_takes_the_shipping_off(): void
    {
        Coupon::query()->create(['code' => 'SHIPFREE', 'type' => 'free_shipping']);
        $cart = $this->cartWith(Product::factory()->create(['price' => 100]), 1);
        $cart->update(['coupon_code' => 'SHIPFREE']);

        $order = $this->place($cart, 'cod');

        $this->assertSame('0.00', $order->shipping_amount);
        $this->assertSame('100.00', $order->total);
    }

    public function test_an_order_paid_after_it_lapsed_opens_again_and_takes_its_stock_again(): void
    {
        $this->bankAccount();
        $product = Product::factory()->create(['stock' => 4]);
        $order = $this->place($this->cartWith($product, 3), 'transfer');
        app(OrderManager::class)->lapse($order);
        $this->assertSame(4, $product->refresh()->stock);

        app(OrderPayments::class)->paid($order->payments()->firstOrFail());

        $order->refresh();
        $this->assertSame(Order::PROCESSING, $order->status);
        $this->assertSame('paid', $order->payment_status);
        $this->assertNull($order->cancelled_at);
        $this->assertSame(1, $product->refresh()->stock);
    }

    public function test_a_key_product_whose_pool_runs_out_waits_for_staff_and_takes_no_key(): void
    {
        $this->bankAccount();
        $product = Product::factory()->digital('keys')->create(['price' => 50]);
        foreach (['KEY-ONE-1111', 'KEY-TWO-2222'] as $code) {
            LicenseKey::query()->create(['product_id' => $product->id, 'code' => $code, 'code_hash' => LicenseKey::hash($code)]);
        }
        $order = $this->place($this->cartWith($product, 2), 'transfer');
        // Between ordering and paying, the pool loses a key (staff removed it, or another order took it).
        LicenseKey::query()->where('code_hash', LicenseKey::hash('KEY-TWO-2222'))->delete();

        app(PaymentSync::class)->activate($order->payments()->firstOrFail());

        $order->refresh();
        $this->assertSame('paid', $order->payment_status);
        $this->assertSame(Order::PROCESSING, $order->status);
        $this->assertNull($order->items()->firstOrFail()->delivered_at);
        $this->assertSame(1, LicenseKey::query()->whereNull('order_item_id')->count());
    }

    private function bankAccount(): void
    {
        PaymentAccount::query()->create(['kind' => 'bank', 'provider' => 'fictional_bank', 'account_name' => 'Fictional Store LLC', 'iban' => 'SA0000000000000000000000']);
    }

    private function cartWith(Product $product, int $quantity, ?string $token = null): Cart
    {
        $cart = Cart::query()->create(['token' => $token ?? str_repeat('a', 40)]);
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
