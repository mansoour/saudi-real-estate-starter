<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Product;
use App\Models\ShippingZone;
use App\Models\User;
use App\Settings\SettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\ActsAsStaff;
use Tests\TestCase;

/**
 * Marketing tags: only with consent ("Accept all"), the cookie notice asking once one is set,
 * and the shop's events written into the pages. The ids are fictional.
 */
class TrackingTest extends TestCase
{
    use ActsAsStaff, RefreshDatabase;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->product = Product::factory()->create(['price' => 100, 'stock' => 5, 'sku' => 'FX-TRACK', 'name' => ['en' => 'Tracked mug']]);
    }

    public function test_without_tags_nothing_is_loaded_and_the_notice_only_informs(): void
    {
        $this->get($this->product->url())->assertOk()
            ->assertDontSee('window.saasTracking = {', false)->assertSee('data-test="cookie-notice"', false)->assertDontSee('data-test="cookie-necessary"', false);
    }

    public function test_tags_wait_for_consent_and_the_notice_asks_again_after_an_earlier_ok(): void
    {
        $this->tags();

        // No answer yet: the notice asks, the tags are written but not started.
        $page = $this->get($this->product->url())->assertOk()->assertSee('data-test="cookie-necessary"', false)->assertSee('Accept all');
        $this->assertStringNotContainsString('saasTracking.consented = true', $page->getContent());

        // "OK" on the old notice was not a yes to the tags.
        $this->withUnencryptedCookie('cookie_notice', 'accepted')->get($this->product->url())->assertSee('data-test="cookie-necessary"', false);

        $declined = $this->withUnencryptedCookie('cookie_notice', 'necessary')->get($this->product->url())->assertDontSee('data-test="cookie-notice"', false);
        $this->assertStringNotContainsString('saasTracking.consented = true', $declined->getContent());

        $accepted = $this->withUnencryptedCookie('cookie_notice', 'all')->get($this->product->url())->assertDontSee('data-test="cookie-notice"', false);
        $this->assertStringContainsString('saasTracking.consented = true', $accepted->getContent());
        $accepted->assertSee('G-FIXTURE01')->assertSee('1234567890');
        $this->assertSame([['view_item', 'FX-TRACK', 100]], $this->events($accepted, fn (array $event) => [$event['name'], $event['data']['items'][0]['id'], $event['data']['value']]));
    }

    public function test_the_shops_events_reach_the_pages_and_a_purchase_is_sent_once(): void
    {
        $this->tags();
        $zone = ShippingZone::query()->create(['name' => ['en' => 'Saudi Arabia'], 'countries' => ['SA']]);
        $method = $zone->methods()->create(['name' => ['en' => 'Standard'], 'rate_type' => 'flat', 'price' => 20, 'cod_allowed' => true]);
        $this->withUnencryptedCookie('cookie_notice', 'all');

        $name = fn (array $event) => $event['name'];

        // Added to the cart: sent on the next page, once.
        $this->post(route('cart.add'), ['product_id' => $this->product->id, 'quantity' => 2])->assertRedirect();
        $cart = $this->get(route('cart.show'))->assertOk();
        $this->assertSame([['add_to_cart', 2, 200]], $this->events($cart, fn (array $event) => [$event['name'], $event['data']['items'][0]['quantity'], $event['data']['value']]));
        $this->assertSame([], $this->events($this->get(route('cart.show')), $name));
        $this->assertSame(['begin_checkout'], $this->events($this->get(route('store.checkout')), $name));

        // Placed: the order page sends the purchase, with its number and total, once.
        $placed = $this->post(route('store.checkout.place'), [
            'name' => 'Fictional Buyer', 'email' => 'buyer@example.test', 'phone' => '0500000001', 'ships' => 1,
            'address' => ['country' => 'SA', 'city' => 'Riyadh', 'street' => '5 Fictional Road'],
            'shipping_method_id' => $method->id, 'payment_method' => 'cod', 'terms' => 1,
        ])->assertRedirect();
        $order = Order::query()->sole();

        $page = $this->get((string) $placed->headers->get('Location'))->assertOk();
        $this->assertSame([['purchase', (string) $order->number, 220]], $this->events($page, fn (array $event) => [$event['name'], $event['data']['transaction_id'], $event['data']['value']]));
        $this->assertSame([], $this->events($this->withSession(['order-status' => 'placed'])->get($order->customerUrl()), $name));
    }

    /**
     * The events a page sends to the tags (decoded from its <x-tracking /> script), each mapped.
     *
     * @param  callable(array<string, mixed>): mixed  $map
     * @return list<mixed>
     */
    private function events(TestResponse $page, callable $map): array
    {
        // Blade's @js writes a list as JSON.parse('…'), or [] when it is empty.
        $this->assertSame(1, preg_match("/events: (?:JSON\\.parse\\('(.*?)'\\)|\\[\\]),/s", (string) $page->getContent(), $match), 'the page has the tags');
        $events = isset($match[1]) ? json_decode((string) json_decode('"'.$match[1].'"'), true) : [];

        return array_map($map, $events);
    }

    public function test_tag_ids_are_checked_when_saved(): void
    {
        $owner = $this->staff('owner');

        $this->actingAsStaff($owner)->put(route('admin.settings.update'), ['settings' => ['tracking_ga4_id' => 'UA-123', 'tracking_snap_pixel_id' => 'not-a-uuid']])
            ->assertSessionHasErrors(['settings.tracking_ga4_id', 'settings.tracking_snap_pixel_id']);
        $this->assertSame('', app(SettingsService::class)->get('tracking.ga4_id'));
    }

    private function tags(): void
    {
        app(SettingsService::class)->update(['tracking.ga4_id' => 'G-FIXTURE01', 'tracking.meta_pixel_id' => '1234567890'], User::factory()->create());
    }
}
