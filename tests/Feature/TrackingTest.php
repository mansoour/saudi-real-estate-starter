<?php

namespace Tests\Feature;

use App\Models\Property;
use App\Models\User;
use App\Settings\SettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\ActsAsStaff;
use Tests\TestCase;

/**
 * Marketing tags: only with consent ("Accept all"), the cookie notice asking once one is set,
 * and the site's events (a property viewed, a request sent) written into the pages. The ids are fictional.
 */
class TrackingTest extends TestCase
{
    use ActsAsStaff, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
    }

    public function test_without_tags_nothing_is_loaded_and_the_notice_only_informs(): void
    {
        $this->get(route('about'))->assertOk()
            ->assertDontSee('window.saasTracking = {', false)->assertSee('data-test="cookie-notice"', false)->assertDontSee('data-test="cookie-necessary"', false);
    }

    public function test_tags_wait_for_consent_and_the_notice_asks_again_after_an_earlier_ok(): void
    {
        $this->tags();

        // No answer yet: the notice asks, the tags are written but not started.
        $page = $this->get(route('about'))->assertOk()->assertSee('data-test="cookie-necessary"', false)->assertSee('Accept all');
        $this->assertStringNotContainsString('saasTracking.consented = true', $page->getContent());

        // "OK" on the old notice was not a yes to the tags.
        $this->withUnencryptedCookie('cookie_notice', 'accepted')->get(route('about'))->assertSee('data-test="cookie-necessary"', false);

        $declined = $this->withUnencryptedCookie('cookie_notice', 'necessary')->get(route('about'))->assertDontSee('data-test="cookie-notice"', false);
        $this->assertStringNotContainsString('saasTracking.consented = true', $declined->getContent());

        $accepted = $this->withUnencryptedCookie('cookie_notice', 'all')->get(route('about'))->assertDontSee('data-test="cookie-notice"', false);
        $this->assertStringContainsString('saasTracking.consented = true', $accepted->getContent());
        $accepted->assertSee('G-FIXTURE01')->assertSee('1234567890');
        $this->assertSame([], $this->events($accepted, fn (array $event) => $event['name']), 'a page with nothing to report sends no event');
    }

    public function test_a_property_view_and_a_sent_request_reach_the_tags(): void
    {
        $this->tags();
        $this->withUnencryptedCookie('cookie_notice', 'all');
        $property = Property::factory()->create(['title' => ['en' => 'Fixture tracked villa'], 'price' => 2500000]);

        $this->assertSame([['view_item', $property->reference(), 2500000]], $this->events($this->get($property->url())->assertOk(),
            fn (array $event) => [$event['name'], $event['data']['items'][0]['id'], (int) $event['data']['value']]));

        // A request sent: the lead is sent on the page that follows, once.
        $this->post(route('requests.wanted.store'), ['name' => 'Fixture Visitor', 'phone' => '0551234567', 'purpose' => 'sale', 'type' => 'villa', 'city' => 'riyadh'])->assertRedirect();
        $this->assertSame(['generate_lead'], $this->events($this->get(route('requests.wanted')), fn (array $event) => $event['name']));
        $this->assertSame([], $this->events($this->get(route('requests.wanted')), fn (array $event) => $event['name']));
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
