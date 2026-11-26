<?php

namespace Tests\Feature\Store;

use App\Models\AuditLog;
use App\Models\Cart;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ShippingZone;
use App\Models\User;
use App\Settings\SettingsService;
use App\Store\Cart\CartService;
use App\Store\Orders\OrderManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Shop orders paid in instalments with Tabby or Tamara: sent to the provider's page, paid only
 * once the provider confirms (and the payment is captured), declined orders handed back to the
 * cart, and refunds sent back. All keys, ids and customers are fictional.
 */
class InstalmentsTest extends TestCase
{
    use RefreshDatabase;

    private const TABBY = 'https://api.tabby.sa';

    private const TAMARA = 'https://api-sandbox.tamara.co';

    private const NOTIFICATION_TOKEN = 'fixture-notification-token';

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        Http::preventStrayRequests();
        config([
            'services.tabby.secret_key' => 'sk_test_fixture',
            'services.tamara.api_token' => 'fixture-api-token',
            'services.tamara.notification_token' => self::NOTIFICATION_TOKEN,
        ]);
        app(SettingsService::class)->update([
            'tabby.enabled' => true, 'tabby.merchant_code' => 'fixture_sa',
            'tamara.enabled' => true, 'tamara.environment' => 'sandbox',
        ], User::factory()->create());
        $zone = ShippingZone::query()->create(['name' => ['en' => 'Saudi Arabia'], 'countries' => ['SA']]);
        $zone->methods()->create(['name' => ['en' => 'Standard'], 'rate_type' => 'flat', 'price' => 20]);
        $this->product = Product::factory()->create(['price' => 100, 'stock' => 5]);
    }

    public function test_tabby_takes_the_order_on_its_page_and_it_is_paid_once_captured(): void
    {
        Http::fake([
            self::TABBY.'/api/v2/checkout' => Http::response($this->tabbySession('created')),
            self::TABBY.'/api/v2/payments/pay-fixture-1' => fn () => Http::response($this->tabbyPayment('AUTHORIZED')),
            self::TABBY.'/api/v2/payments/pay-fixture-1/captures' => fn () => Http::response($this->tabbyPayment('CLOSED', captured: true)),
        ]);
        $this->post(route('cart.add'), ['product_id' => $this->product->id, 'quantity' => 2]);
        $this->assertContains('tabby', $this->offered());

        $this->placeWith('tabby', addToCart: false)->assertRedirect('https://checkout.tabby.ai/?sessionId=fixture');

        $order = Order::query()->sole();
        $this->assertSame([Order::PENDING, 3], [$order->status, $this->product->refresh()->stock]);
        // The lines, shipping and tax add up to the total (prices include VAT, so no tax on top).
        Http::assertSent(fn (Request $request) => $request->url() === self::TABBY.'/api/v2/checkout'
            && $request->hasHeader('Authorization', 'Bearer sk_test_fixture')
            && $request['merchant_code'] === 'fixture_sa'
            && $request['payment']['amount'] === '220.00'
            && $request['payment']['order']['reference_id'] === $order->number
            && $request['payment']['order']['items'][0]['unit_price'] === '100.00'
            && $request['payment']['order']['items'][0]['quantity'] === 2
            && $request['payment']['order']['shipping_amount'] === '20.00'
            && $request['payment']['order']['tax_amount'] === '0.00');

        // Back from Tabby: the payment is read back, captured, and the order is paid.
        $this->get(route('orders.paid', ['order' => $order->number, 'key' => $order->access_token]))->assertRedirect();

        $this->assertSame(['paid', Order::PROCESSING], [$order->refresh()->payment_status, $order->status]);
        $this->assertSame(Payment::PAID, $order->payments()->sole()->status);
        Http::assertSent(fn (Request $request) => $request->url() === self::TABBY.'/api/v2/payments/pay-fixture-1/captures'
            && $request['amount'] === '220.00' && str_starts_with($request['reference_id'], 'capture-'.$order->number));
    }

    public function test_an_order_tabby_turns_down_is_withdrawn_and_its_items_go_back_in_the_cart(): void
    {
        Http::fake([self::TABBY.'/api/v2/checkout' => Http::response($this->tabbySession('rejected'))]);

        $this->placeWith('tabby')->assertRedirect(route('store.checkout'))->assertSessionHasErrors('checkout');

        $order = Order::query()->sole();
        $this->assertSame(Order::CANCELLED, $order->status);
        $this->assertSame(5, $this->product->refresh()->stock);
        $this->assertSame(2, app(CartService::class)->count(Cart::query()->latest('id')->first()));
        $this->get(route('cart.show'))->assertOk()->assertSee('data-test="cart-line"', false);
        Notification::assertNothingSent();
    }

    public function test_tabby_webhooks_only_name_a_payment_that_is_then_read_back(): void
    {
        Http::fake([
            self::TABBY.'/api/v2/checkout' => Http::response($this->tabbySession('created')),
            // Someone posting "authorized" for a payment Tabby still has as created changes nothing.
            self::TABBY.'/api/v2/payments/pay-fixture-1' => fn () => Http::response($this->tabbyPayment('CREATED')),
        ]);
        $this->placeWith('tabby');

        $this->postJson(route('webhooks.tabby'), ['id' => 'unknown-payment', 'status' => 'authorized'])->assertNotFound();
        $this->postJson(route('webhooks.tabby'), ['id' => 'pay-fixture-1', 'status' => 'authorized'])->assertOk();

        $this->assertSame('unpaid', Order::query()->sole()->payment_status);
    }

    public function test_a_tabby_payment_for_another_amount_is_not_accepted(): void
    {
        Http::fake([
            self::TABBY.'/api/v2/checkout' => Http::response($this->tabbySession('created')),
            self::TABBY.'/api/v2/payments/pay-fixture-1' => fn () => Http::response(['amount' => '1.00'] + $this->tabbyPayment('AUTHORIZED')),
        ]);
        $this->placeWith('tabby');

        $this->postJson(route('webhooks.tabby'), ['id' => 'pay-fixture-1'])->assertOk();

        $this->assertSame('unpaid', Order::query()->sole()->payment_status);
        $this->assertSame([Payment::FAILED, 'mismatch_amount'], [Payment::query()->sole()->status, Payment::query()->sole()->failure_reason]);
        Http::assertNotSent(fn (Request $request) => str_ends_with($request->url(), '/captures'));
    }

    public function test_a_refund_of_a_tabby_order_goes_back_through_tabby(): void
    {
        Http::fake([
            self::TABBY.'/api/v2/checkout' => Http::response($this->tabbySession('created')),
            self::TABBY.'/api/v2/payments/pay-fixture-1' => fn () => Http::response($this->tabbyPayment('CLOSED', captured: true)),
            self::TABBY.'/api/v2/payments/pay-fixture-1/refunds' => fn () => Http::response(['refunds' => [['id' => 'refund-fixture-9', 'amount' => '50.00']]] + $this->tabbyPayment('CLOSED', captured: true)),
        ]);
        $this->placeWith('tabby');
        $this->postJson(route('webhooks.tabby'), ['id' => 'pay-fixture-1'])->assertOk();
        $order = Order::query()->sole();

        app(OrderManager::class)->refund($order, 50, [], 'Fixture refund', User::factory()->create(), sendBack: true);

        $this->assertSame(['50.00', 'partially_refunded'], [$order->refresh()->refunded_amount, $order->payment_status]);
        Http::assertSent(fn (Request $request) => $request->url() === self::TABBY.'/api/v2/payments/pay-fixture-1/refunds' && $request['amount'] === '50.00');
        $this->assertSame('refund-fixture-9', AuditLog::query()->where('action', 'payments.refund_sent')->sole()->metadata['refund_transaction']);
    }

    public function test_a_tamara_order_is_authorised_and_captured_from_its_signed_notification(): void
    {
        Http::fake([
            self::TAMARA.'/checkout' => Http::response(['order_id' => 'tamara-order-1', 'checkout_id' => 'checkout-1', 'checkout_url' => 'https://checkout-sandbox.tamara.co/fixture', 'status' => 'new']),
            self::TAMARA.'/orders/tamara-order-1' => fn () => Http::response($this->tamaraOrder('approved')),
            self::TAMARA.'/orders/tamara-order-1/authorise' => Http::response(['order_id' => 'tamara-order-1', 'status' => 'authorised']),
            self::TAMARA.'/payments/capture' => Http::response(['capture_id' => 'capture-1', 'order_id' => 'tamara-order-1', 'status' => 'fully_captured']),
        ]);

        $this->placeWith('tamara')->assertRedirect('https://checkout-sandbox.tamara.co/fixture');
        $order = Order::query()->sole();
        Http::assertSent(fn (Request $request) => $request->url() === self::TAMARA.'/checkout'
            && $request['order_reference_id'] === $order->number
            && $request['total_amount'] === ['amount' => 220.0, 'currency' => 'SAR']
            && $request['items'][0]['total_amount']['amount'] == 200
            && $request['shipping_amount']['amount'] == 20
            && $request['tax_amount']['amount'] == 0
            && $request['risk_assessment']['account_creation_date'] === $order->created_at->format('d-m-Y')
            && $request['risk_assessment']['date_first_paid'] === null);

        // Unsigned, or signed with another token: refused, nothing asked of Tamara.
        $this->postJson(route('webhooks.tamara'), ['order_id' => 'tamara-order-1', 'event_type' => 'order_approved'])->assertForbidden();
        $this->postJson(route('webhooks.tamara').'?tamaraToken='.$this->jwt('another-token'), ['order_id' => 'tamara-order-1'])->assertForbidden();
        $this->assertSame('unpaid', $order->refresh()->payment_status);

        $this->postJson(route('webhooks.tamara').'?tamaraToken='.$this->jwt(self::NOTIFICATION_TOKEN), ['order_id' => 'tamara-order-1', 'event_type' => 'order_approved'])->assertOk();

        $this->assertSame(['paid', Order::PROCESSING], [$order->refresh()->payment_status, $order->status]);
        Http::assertSent(fn (Request $request) => $request->url() === self::TAMARA.'/payments/capture'
            && $request['order_id'] === 'tamara-order-1' && $request['total_amount'] === ['amount' => 220.0, 'currency' => 'SAR']);
    }

    public function test_a_refund_of_a_tamara_order_goes_back_through_tamara(): void
    {
        Http::fake([
            self::TAMARA.'/checkout' => Http::response(['order_id' => 'tamara-order-1', 'checkout_id' => 'checkout-1', 'checkout_url' => 'https://checkout-sandbox.tamara.co/fixture']),
            self::TAMARA.'/orders/tamara-order-1' => fn () => Http::response($this->tamaraOrder('fully_captured')),
            self::TAMARA.'/payments/simplified-refund/tamara-order-1' => Http::response(['refund_id' => 'tamara-refund-1', 'status' => 'partially_refunded']),
        ]);
        $this->placeWith('tamara');
        $order = Order::query()->sole();
        $this->get(route('orders.paid', ['order' => $order->number, 'key' => $order->access_token]));
        $this->assertTrue($order->refresh()->isPaid());

        app(OrderManager::class)->refund($order, 70, [], 'Fixture refund', User::factory()->create(), sendBack: true);

        $this->assertSame('70.00', $order->refresh()->refunded_amount);
        Http::assertSent(fn (Request $request) => $request->url() === self::TAMARA.'/payments/simplified-refund/tamara-order-1'
            && $request['total_amount'] === ['amount' => 70.0, 'currency' => 'SAR'] && $request['comment'] === 'Fixture refund');
    }

    public function test_instalments_are_not_offered_until_switched_on_and_set_up(): void
    {
        app(SettingsService::class)->update(['tabby.enabled' => false], User::factory()->create());
        config(['services.tamara.notification_token' => null]);
        $this->post(route('cart.add'), ['product_id' => $this->product->id, 'quantity' => 1]);

        $offered = $this->offered();
        $this->assertNotContains('tabby', $offered);
        $this->assertNotContains('tamara', $offered);
    }

    /**
     * The ways to pay checkout offers now, for an address in Riyadh.
     *
     * @return list<string>
     */
    private function offered(): array
    {
        return $this->postJson(route('store.checkout.quote'), ['country' => 'SA', 'city' => 'Riyadh'])->assertOk()->json('data.payment_methods');
    }

    private function placeWith(string $method, bool $addToCart = true): TestResponse
    {
        if ($addToCart) {
            $this->post(route('cart.add'), ['product_id' => $this->product->id, 'quantity' => 2]);
        }

        return $this->post(route('store.checkout.place'), [
            'name' => 'Fictional Buyer', 'email' => 'buyer@example.test', 'phone' => '0500000001', 'ships' => 1,
            'address' => ['country' => 'SA', 'city' => 'Riyadh', 'street' => '3 Fictional Road'],
            'shipping_method_id' => ShippingZone::query()->first()->methods()->first()->id,
            'payment_method' => $method, 'terms' => 1,
        ]);
    }

    /** @return array<string, mixed> */
    private function tabbySession(string $status): array
    {
        return [
            'id' => 'session-fixture-1',
            'status' => $status,
            'payment' => ['id' => 'pay-fixture-1', 'status' => 'CREATED'],
            'configuration' => [
                'available_products' => $status === 'created' ? ['installments' => [['web_url' => 'https://checkout.tabby.ai/?sessionId=fixture']]] : [],
                'products' => ['installments' => ['rejection_reason' => $status === 'created' ? null : 'not_available']],
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function tabbyPayment(string $status, bool $captured = false): array
    {
        return [
            'id' => 'pay-fixture-1', 'status' => $status, 'amount' => '220.00', 'currency' => 'SAR',
            'order' => ['reference_id' => (string) Order::query()->value('number')],
            'captures' => $captured ? [['id' => 'cap-1', 'amount' => '220.00']] : [],
            'refunds' => [],
        ];
    }

    /** @return array<string, mixed> */
    private function tamaraOrder(string $status): array
    {
        return ['order_id' => 'tamara-order-1', 'order_reference_id' => (string) Order::query()->value('number'), 'status' => $status, 'total_amount' => ['amount' => 220.0, 'currency' => 'SAR']];
    }

    /** A notification token as Tamara signs it (HS256). */
    private function jwt(string $secret): string
    {
        $encode = fn (array $part) => rtrim(strtr(base64_encode((string) json_encode($part)), '+/', '-_'), '=');
        $unsigned = $encode(['typ' => 'JWT', 'alg' => 'HS256']).'.'.$encode(['iat' => now()->getTimestamp(), 'exp' => now()->addMinutes(15)->getTimestamp(), 'iss' => 'Tamara']);

        return $unsigned.'.'.rtrim(strtr(base64_encode(hash_hmac('sha256', $unsigned, $secret, true)), '+/', '-_'), '=');
    }
}
