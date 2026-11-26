<?php

namespace Tests\Feature\Store;

use App\Models\Coupon;
use App\Models\LicenseKey;
use App\Models\Order;
use App\Models\PaymentAccount;
use App\Models\Product;
use App\Models\ShippingZone;
use App\Models\User;
use App\Settings\SettingsService;
use App\Store\Notifications\GuestOrderNotification;
use App\Store\Orders\OrderManager;
use App\Support\UploadStorage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class StorefrontTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $zone = ShippingZone::query()->create(['name' => ['en' => 'Saudi Arabia', 'ar' => 'السعودية'], 'countries' => ['SA']]);
        $zone->methods()->create(['name' => ['en' => 'Standard', 'ar' => 'عادي'], 'rate_type' => 'flat', 'price' => 25, 'cod_allowed' => true]);
    }

    public function test_the_shop_lists_and_searches_products_in_both_languages(): void
    {
        Product::factory()->create(['name' => ['en' => 'Canvas tote', 'ar' => 'حقيبة قماش']]);
        Product::factory()->draft()->create(['name' => ['en' => 'Hidden draft', 'ar' => 'مسودة']]);

        $this->get(route('shop.index'))->assertOk()->assertSee('Canvas tote')->assertDontSee('Hidden draft');
        $this->get(route('shop.index', ['q' => 'حقيبة']))->assertOk()->assertSee('Canvas tote');
        $this->get(route('shop.index', ['q' => 'nothing-like-this']))->assertOk()->assertSee('data-test="shop-empty"', false);
    }

    public function test_arabic_searches_find_products_however_the_letters_are_spelled(): void
    {
        Product::factory()->create(['name' => ['en' => 'Red shirt', 'ar' => 'قميص أحمر']]);
        Product::factory()->create(['name' => ['en' => 'Gift basket', 'ar' => 'سلّة هدايا']]);

        $this->get(route('shop.index', ['q' => 'احمر']))->assertOk()->assertSee('Red shirt')->assertDontSee('Gift basket');
        $this->get(route('shop.index', ['q' => 'سله']))->assertOk()->assertSee('Gift basket')->assertDontSee('Red shirt');
        $this->get(route('shop.index', ['q' => 'سلة']))->assertOk()->assertSee('Gift basket');
    }

    public function test_the_price_filter_and_search_see_the_variants(): void
    {
        Product::factory()->create(['name' => ['en' => 'Plain mug'], 'price' => 100]);
        $shirt = Product::factory()->create(['name' => ['en' => 'Linen shirt'], 'price' => 100]);
        $size = $shirt->options()->create(['name' => ['en' => 'Size']]);
        $large = $size->values()->create(['value' => ['en' => 'Large']]);
        $shirt->variants()->create(['option_value_ids' => [$large->id], 'sku' => 'LIN-SHIRT-L', 'price' => 250, 'stock' => 3, 'is_active' => true]);

        $this->get(route('shop.index', ['min' => 200]))->assertOk()->assertSee('Linen shirt')->assertDontSee('Plain mug');
        $this->get(route('shop.index', ['max' => 150]))->assertOk()->assertSee('Plain mug')->assertDontSee('Linen shirt');
        $this->get(route('shop.index', ['q' => 'lin-shirt-l']))->assertOk()->assertSee('Linen shirt')->assertDontSee('Plain mug');
    }

    public function test_a_guest_orders_with_cash_on_delivery_and_opens_the_order_by_its_link_only(): void
    {
        $product = Product::factory()->create(['price' => 100, 'stock' => 3]);
        $this->get($product->url())->assertOk()->assertSee('data-test="add-to-cart"', false);

        $this->post(route('cart.add'), ['product_id' => $product->id, 'quantity' => 2])->assertRedirect();
        $this->get(route('cart.show'))->assertOk()->assertSee('data-test="cart-line"', false);
        $this->get(route('store.checkout'))->assertOk()->assertSee('data-test="checkout-form"', false);

        $response = $this->post(route('store.checkout.place'), [
            'name' => 'Fictional Guest', 'email' => 'guest@example.test', 'phone' => '0500000001', 'ships' => 1,
            'address' => ['country' => 'SA', 'city' => 'Jeddah', 'street' => '2 Fictional Road'],
            'shipping_method_id' => ShippingZone::query()->first()->methods()->first()->id,
            'payment_method' => 'cod', 'terms' => 1,
        ]);

        $order = Order::query()->sole();
        $response->assertRedirect($order->customerUrl());
        $this->assertSame('+966500000001', $order->customer_phone);
        $this->assertSame('225.00', $order->total);
        Notification::assertSentTo(new AnonymousNotifiable, GuestOrderNotification::class, fn ($notification, $channels, $notifiable) => $notifiable->routes['mail'] === 'guest@example.test' && $notification->type === 'order_placed');

        $this->flushSession();
        $this->get(route('orders.show', $order))->assertNotFound();
        $this->get($order->customerUrl())->assertOk()->assertSee('data-test="order-page"', false)->assertSee('Fictional Guest');

        $this->flushSession();
        $this->post(route('orders.track.find'), ['number' => '#'.$order->number, 'email' => 'GUEST@example.test'])->assertRedirect($order->customerUrl());
        $this->post(route('orders.track.find'), ['number' => $order->number, 'email' => 'someone@example.test'])->assertSessionHasErrors('number');
    }

    public function test_a_coupon_takes_its_discount_and_one_that_does_not_apply_is_refused(): void
    {
        $product = Product::factory()->create(['price' => 200]);
        Coupon::query()->create(['code' => 'save10', 'type' => 'percent', 'value' => 10]);
        Coupon::query()->create(['code' => 'BIGCART', 'type' => 'fixed', 'value' => 50, 'min_subtotal' => 1000]);
        $this->post(route('cart.add'), ['product_id' => $product->id]);

        $this->post(route('cart.coupon'), ['code' => 'bigcart'])->assertSessionHasErrors('code');
        $this->post(route('cart.coupon'), ['code' => 'save10'])->assertSessionHas('cart-status', 'coupon-applied');
        $this->get(route('cart.show'))->assertSee('SAVE10')->assertSee('20');
    }

    public function test_a_member_downloads_a_digital_purchase_until_the_limit(): void
    {
        Storage::fake(UploadStorage::DISK);
        UploadStorage::disk()->put('product-files/guide.pdf', 'fictional file');
        $product = Product::factory()->digital('download')->create(['price' => 30, 'download_limit' => 1]);
        $product->files()->create(['name' => 'guide.pdf', 'path' => 'product-files/guide.pdf', 'size' => 14, 'mime' => 'application/pdf']);
        $member = User::factory()->create();

        $this->actingAs($member)->post(route('cart.add'), ['product_id' => $product->id]);
        app(SettingsService::class)->update(['store.pay_online' => false], User::factory()->create());
        $order = $this->placeTransfer($member);
        app(OrderManager::class)->markPaid($order);

        $grant = $order->items()->first()->downloads()->sole();
        $this->actingAs($member)->get(route('downloads.index'))->assertOk()->assertSee('guide.pdf');
        $this->get($grant->url())->assertOk();
        $this->get($grant->url())->assertStatus(410)->assertSee('data-test="download-unavailable"', false);
        $this->assertSame(Order::COMPLETED, $order->refresh()->status);
    }

    public function test_a_license_key_reaches_the_customer_by_email_with_the_order(): void
    {
        $product = Product::factory()->digital('keys')->create(['price' => 0]);
        LicenseKey::query()->create(['product_id' => $product->id, 'code' => 'FICTIONAL-KEY-0001', 'code_hash' => LicenseKey::hash('FICTIONAL-KEY-0001')]);
        $this->post(route('cart.add'), ['product_id' => $product->id]);

        // Nothing to pay: the order is paid at once, and the payment email carries the key.
        $this->post(route('store.checkout.place'), ['name' => 'Fictional Buyer', 'email' => 'buyer@example.test', 'phone' => '0500000002', 'payment_method' => 'online', 'terms' => 1])->assertRedirect();

        $order = Order::query()->sole();
        $this->assertSame('free', $order->payment_method);
        $this->assertSame(Order::COMPLETED, $order->status);
        Notification::assertSentTo(new AnonymousNotifiable, GuestOrderNotification::class, function (GuestOrderNotification $notification) {
            return $notification->type === 'order_paid' && str_contains((string) $notification->toMail(new AnonymousNotifiable)->render(), 'FICTIONAL-KEY-0001');
        });
        $this->get($order->customerUrl())->assertSee('FICTIONAL-KEY-0001');
    }

    public function test_the_shop_is_hidden_when_switched_off_but_orders_stay_reachable(): void
    {
        $order = Order::factory()->create();
        app(SettingsService::class)->update(['store.enabled' => false], User::factory()->create());

        $this->get(route('shop.index'))->assertNotFound();
        $this->get(route('cart.show'))->assertNotFound();
        $this->get($order->customerUrl())->assertOk();
    }

    private function placeTransfer(User $member): Order
    {
        PaymentAccount::query()->create(['kind' => 'bank', 'provider' => 'fictional_bank', 'account_name' => 'Fictional Store LLC', 'iban' => 'SA0000000000000000000000']);
        $this->actingAs($member)->post(route('store.checkout.place'), ['name' => $member->name, 'email' => $member->email, 'phone' => '0500000003', 'payment_method' => 'transfer', 'terms' => 1])->assertRedirect();

        return Order::query()->latest('id')->firstOrFail();
    }
}
