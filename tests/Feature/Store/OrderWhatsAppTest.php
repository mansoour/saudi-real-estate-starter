<?php

namespace Tests\Feature\Store;

use App\Models\Order;
use App\Models\Product;
use App\Models\ShippingZone;
use App\Services\Chats\ChatChannels;
use App\Settings\SettingsService;
use App\Store\Orders\OrderManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\ActsAsStaff;
use Tests\TestCase;

/**
 * Shop orders on WhatsApp: updates to customers who asked for them, and the cash on delivery
 * confirmation answered with its buttons (through YCloud's signed webhook). Numbers, names and
 * keys are fictional.
 */
class OrderWhatsAppTest extends TestCase
{
    use ActsAsStaff, RefreshDatabase;

    private const SECRET = 'fixture-webhook-secret';

    private const CUSTOMER = '966500000001';

    private Product $product;

    private int $event = 1;

    /** WhatsApp refuses what is sent (a template not approved). */
    private bool $refused = false;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        Http::fake(['api.ycloud.com/*' => fn () => $this->refused
            ? Http::response(['error' => ['message' => 'Template not approved']], 400)
            : Http::response(['id' => 'yc_fixture', 'status' => 'accepted'])]);
        config(['services.ycloud.key' => 'fixture-ycloud-key', 'services.ycloud.webhook_secret' => self::SECRET]);
        $channels = app(ChatChannels::class)->all();
        $channels['whatsapp'] = [...$channels['whatsapp'], 'enabled' => true, 'number' => '+966 11 000 0000', 'template' => 'order_update', 'template_language' => 'ar'];
        app(ChatChannels::class)->save($channels, $this->staff('owner'));
        app(SettingsService::class)->update([
            'store.whatsapp_updates' => true, 'store.cod_confirm' => true, 'store.cod_confirm_template' => 'cod_confirm',
        ], $this->staff('owner'));
        $zone = ShippingZone::query()->create(['name' => ['en' => 'Saudi Arabia'], 'countries' => ['SA']]);
        $zone->methods()->create(['name' => ['en' => 'Standard'], 'rate_type' => 'flat', 'price' => 20, 'cod_allowed' => true]);
        $this->product = Product::factory()->create(['price' => 100, 'stock' => 5]);
    }

    public function test_a_cash_on_delivery_order_is_confirmed_with_the_button_from_the_customers_number(): void
    {
        $this->order()->assertRedirect();
        $order = Order::query()->sole();

        // One message: the confirmation (the "order placed" update would say the same).
        $sent = $this->templates();
        $this->assertCount(1, $sent);
        $template = $sent[0]['template'];
        $this->assertSame(['cod_confirm', 'ar', '+'.self::CUSTOMER], [$template['name'], $template['language']['code'], $sent[0]['to']]);
        // Spaces made plain: WhatsApp refuses some whitespace in template values.
        $this->assertSame(['Fictional', '#'.$order->number, str_replace("\u{00A0}", ' ', $order->money($order->total))], array_column($template['components'][0]['parameters'], 'text'));
        [$confirm, $cancel] = [$template['components'][1]['parameters'][0]['payload'], $template['components'][2]['parameters'][0]['payload']];
        $this->assertStringStartsWith('cod:confirm:'.$order->id.':', $confirm);
        $this->assertStringStartsWith('cod:cancel:'.$order->id.':', $cancel);
        $this->assertSame('sent', $order->refresh()->cod_confirmation);

        // From another number, or with a code made up for the order: nothing happens.
        $this->press($confirm, '966500000999');
        $this->press('cod:confirm:'.$order->id.':'.str_repeat('a', 20));
        $this->assertSame('sent', $order->refresh()->cod_confirmation);

        $this->press($confirm);

        $this->assertSame('confirmed', $order->refresh()->cod_confirmation);
        $this->assertNotNull($order->cod_confirmed_at);
        $this->assertStringContainsString('#'.$order->number, $this->lastText());
    }

    public function test_the_cancel_button_cancels_the_order_and_its_stock_goes_back(): void
    {
        $this->order();
        $order = Order::query()->sole();
        $this->assertSame(3, $this->product->refresh()->stock);
        $cancel = $this->templates()[0]['template']['components'][2]['parameters'][0]['payload'];

        $this->press($cancel);

        $this->assertSame([Order::CANCELLED, 'declined'], [$order->refresh()->status, $order->cod_confirmation]);
        $this->assertSame(5, $this->product->refresh()->stock);
        // The reply says it; no second "cancelled" template on top of it.
        $this->assertCount(1, $this->templates());
        $this->assertStringContainsString('#'.$order->number, $this->lastText());
    }

    public function test_order_updates_go_to_customers_who_asked_for_them(): void
    {
        app(SettingsService::class)->update(['store.cod_confirm' => false], $this->staff('owner'));
        $this->order();
        $order = Order::query()->sole();
        $item = $order->items()->sole();

        app(OrderManager::class)->ship($order, [$item->id => 2], null, 'Fixture Express', 'FX1', null, $this->staff('owner'));

        $sent = $this->templates();
        $this->assertSame(['order_update', 'order_update'], array_column(array_column($sent, 'template'), 'name'));
        $values = array_column($sent[1]['template']['components'][0]['parameters'], 'text');
        $this->assertStringContainsString($order->customerUrl(), $values[1]);
        $this->assertStringNotContainsString("\n", $values[1]);
        $this->assertSame([], $sent[1]['template']['components'][1] ?? []);
    }

    public function test_nothing_goes_on_whatsapp_when_the_customer_unticks_the_box(): void
    {
        $this->order(['whatsapp_updates' => '0']);

        $this->assertSame([], $this->templates());
        $this->assertFalse(Order::query()->sole()->whatsapp_updates);
        $this->assertNull(Order::query()->sole()->cod_confirmation);
    }

    public function test_staff_see_unconfirmed_orders_and_can_confirm_one_after_a_call(): void
    {
        $this->refused = true;
        $this->order();
        $order = Order::query()->sole();
        $this->assertSame('failed', $order->refresh()->cod_confirmation);
        $owner = $this->staff('owner');

        $this->actingAsStaff($owner)->get(route('admin.store.orders.index', ['tab' => 'unconfirmed']))->assertOk()->assertSee('#'.$order->number);
        $this->actingAsStaff($owner)->get(route('admin.store.orders.show', $order))->assertOk()->assertSee('data-test="cod-confirmation"', false);
        $this->actingAsStaff($owner)->post(route('admin.store.orders.cod-confirm', $order))->assertSessionHas('status', 'cod-confirmed');

        $this->assertSame('confirmed', $order->refresh()->cod_confirmation);
        $this->actingAsStaff($owner)->get(route('admin.store.orders.index', ['tab' => 'unconfirmed']))->assertOk()->assertDontSee('#'.$order->number);
    }

    /** @param  array<string, string>  $overrides */
    private function order(array $overrides = []): TestResponse
    {
        $this->post(route('cart.add'), ['product_id' => $this->product->id, 'quantity' => 2]);

        return $this->post(route('store.checkout.place'), [
            'name' => 'Fictional Buyer', 'email' => 'buyer@example.test', 'phone' => '0500000001', 'ships' => 1,
            'address' => ['country' => 'SA', 'city' => 'Riyadh', 'street' => '4 Fictional Road'],
            'shipping_method_id' => ShippingZone::query()->first()->methods()->first()->id,
            'payment_method' => 'cod', 'terms' => 1, 'whatsapp_updates' => '1',
            ...$overrides,
        ]);
    }

    /** The customer presses a template's button (its payload comes back through YCloud's webhook). */
    private function press(string $payload, string $from = self::CUSTOMER): void
    {
        $body = (string) json_encode(['id' => 'evt_'.$this->event++, 'type' => 'whatsapp.inbound_message.received', 'whatsappInboundMessage' => [
            'wamid' => 'wamid.'.$this->event, 'from' => '+'.$from, 'to' => '+96611000000', 'type' => 'button', 'button' => ['payload' => $payload, 'text' => 'Confirm'],
        ]]);
        $time = time();
        $this->call('POST', route('webhooks.ycloud'), server: ['CONTENT_TYPE' => 'application/json', 'HTTP_YCLOUD_SIGNATURE' => 't='.$time.',s='.hash_hmac('sha256', $time.'.'.$body, self::SECRET)], content: $body)
            ->assertNoContent();
    }

    /** @return list<array<string, mixed>> the templates sent to YCloud */
    private function templates(): array
    {
        return collect(Http::recorded())->map(fn (array $pair) => $pair[0])
            ->filter(fn (Request $request) => str_contains($request->url(), 'api.ycloud.com') && $request['type'] === 'template')
            ->map(fn (Request $request) => $request->data())->values()->all();
    }

    private function lastText(): string
    {
        return (string) collect(Http::recorded())->map(fn (array $pair) => $pair[0])
            ->filter(fn (Request $request) => str_contains($request->url(), 'api.ycloud.com') && $request['type'] === 'text')->last()?->data()['text']['body'];
    }
}
