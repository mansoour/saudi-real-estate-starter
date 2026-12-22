<?php

namespace Tests\Feature;

use App\Models\Property;
use App\Models\User;
use App\Notifications\MemberNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\Concerns\ActsAsStaff;
use Tests\TestCase;

/**
 * Properties: the public lists (all, for sale, for rent, as cards or on a map) with their
 * filters, each property's page, and staff adding, publishing and picturing properties.
 * Fictional properties (test data).
 */
class PropertiesTest extends TestCase
{
    use ActsAsStaff, RefreshDatabase;

    /** @return array<string, mixed> a complete property form */
    private function form(array $overrides = []): array
    {
        return array_replace([
            'purpose' => 'sale', 'type' => 'villa', 'status' => 'available',
            'title' => ['en' => 'Fixture villa in Hittin', 'ar' => 'فيلا تجريبية في حطين'],
            'description' => ['en' => 'Fixture description.'],
            'city' => 'riyadh', 'district' => 'hittin', 'latitude' => '24.7700000', 'longitude' => '46.6000000',
            'price' => '2500000', 'area' => '450', 'bedrooms' => '5', 'bathrooms' => '6', 'living_rooms' => '2',
            'amenities' => ['parking', 'pool'], 'ad_license' => '7200000001', 'negotiable' => '1',
        ], $overrides);
    }

    public function test_only_available_and_reserved_properties_are_listed_and_sold_ones_keep_their_page(): void
    {
        $available = Property::factory()->create(['title' => ['en' => 'Fixture available home']]);
        $reserved = Property::factory()->create(['status' => 'reserved', 'title' => ['en' => 'Fixture reserved home']]);
        $sold = Property::factory()->create(['status' => 'sold', 'title' => ['en' => 'Fixture sold home']]);
        $draft = Property::factory()->draft()->create(['title' => ['en' => 'Fixture draft home']]);
        $later = Property::factory()->create(['published_at' => now()->addDay(), 'title' => ['en' => 'Fixture future home']]);

        $this->get(route('properties.index'))->assertOk()
            ->assertSee('Fixture available home')->assertSee('Fixture reserved home')
            ->assertDontSee('Fixture sold home')->assertDontSee('Fixture draft home')->assertDontSee('Fixture future home');

        $this->get($sold->url())->assertOk()->assertSee('data-test="property-status-notice"', false)->assertSee(__('properties.show.status_notice.sold'));
        $this->get($draft->url())->assertNotFound();
        $this->get($later->url())->assertNotFound();
        $this->get($available->url())->assertOk()->assertDontSee('data-test="property-status-notice"', false);
        $this->get($reserved->url())->assertOk()->assertSee(__('properties.show.status_notice.reserved'));

        // Staff who manage properties preview a draft.
        $this->actingAsStaff($this->staff())->get($draft->url())->assertOk()->assertSee(__('properties.show.status_notice.draft'));
    }

    public function test_sale_and_rent_pages_and_the_filters_narrow_the_list(): void
    {
        Property::factory()->create(['title' => ['en' => 'Fixture Malqa villa'], 'district' => 'al_malqa', 'price' => 3000000, 'bedrooms' => 5, 'area' => 500]);
        Property::factory()->create(['title' => ['en' => 'Fixture Hittin villa'], 'district' => 'hittin', 'price' => 1800000, 'bedrooms' => 4, 'area' => 350]);
        Property::factory()->forRent()->create(['title' => ['en' => 'Fixture Jeddah flat'], 'city' => 'jeddah', 'district' => 'al_shati', 'bedrooms' => 2, 'area' => 120]);

        $this->get(route('properties.sale'))->assertOk()->assertSee('Fixture Malqa villa')->assertDontSee('Fixture Jeddah flat');
        $this->get(route('properties.rent'))->assertOk()->assertSee('Fixture Jeddah flat')->assertDontSee('Fixture Malqa villa')
            ->assertSee(__('properties.per_period', ['period' => __('properties.rent_periods_short.yearly')]));

        $this->get(route('properties.index', ['city' => 'riyadh', 'district' => 'hittin']))->assertSee('Fixture Hittin villa')->assertDontSee('Fixture Malqa villa');
        $this->get(route('properties.index', ['min_price' => 2000000]))->assertSee('Fixture Malqa villa')->assertDontSee('Fixture Hittin villa');
        $this->get(route('properties.index', ['bedrooms' => 5]))->assertSee('Fixture Malqa villa')->assertDontSee('Fixture Hittin villa');
        $this->get(route('properties.index', ['max_area' => 200]))->assertSee('Fixture Jeddah flat')->assertDontSee('Fixture Hittin villa');
        $this->get(route('properties.index', ['q' => 'Hittin']))->assertSee('Fixture Hittin villa')->assertDontSee('Fixture Malqa villa');

        // A reference finds its property; a district of another city is ignored, not an error.
        $id = Property::query()->where('district', 'al_malqa')->value('id');
        $this->get(route('properties.index', ['q' => 'P-'.str_pad((string) $id, 5, '0', STR_PAD_LEFT)]))->assertSee('Fixture Malqa villa')->assertDontSee('Fixture Hittin villa');
        $this->get(route('properties.index', ['city' => 'jeddah', 'district' => 'hittin']))->assertOk()->assertSee('Fixture Jeddah flat');

        $page = $this->get(route('properties.index', ['sort' => 'price_asc', 'purpose' => 'sale']))->getContent();
        $this->assertLessThan(strpos($page, 'Fixture Malqa villa'), strpos($page, 'Fixture Hittin villa'));
    }

    public function test_the_map_view_shows_pins_with_a_key_and_the_list_without_one(): void
    {
        Property::factory()->create(['title' => ['en' => 'Fixture pinned home']]);
        Property::factory()->create(['title' => ['en' => 'Fixture unpinned home'], 'latitude' => null, 'longitude' => null]);

        $this->get(route('properties.index', ['view' => 'map']))->assertOk()->assertSee('data-test="map-unavailable"', false);

        config(['services.google_maps.key' => 'fixture-maps-key']);
        $response = $this->get(route('properties.index', ['view' => 'map']))->assertOk()->assertSee('data-test="property-map"', false);
        $pins = $response->viewData('pins');
        $this->assertSame(['Fixture pinned home'], array_column($pins, 'title'));
        $this->assertSame(24.81, round($pins[0]['lat'], 2));
        $response->assertSee('fixture-maps-key');
    }

    public function test_a_property_page_shows_its_details_licence_and_map_and_counts_a_visit_once(): void
    {
        $property = Property::factory()->create(['title' => ['en' => 'Fixture detail villa'], 'floor' => null, 'facing' => 'north', 'furnishing' => 'furnished']);
        $similar = Property::factory()->create(['title' => ['en' => 'Fixture neighbour villa']]);
        Property::factory()->forRent()->create(['title' => ['en' => 'Fixture rental elsewhere']]);

        $this->get($property->url())->assertOk()
            ->assertSee('Fixture detail villa')->assertSee($property->reference())
            ->assertSee('data-test="property-ad-license"', false)->assertSee('7100000000')
            ->assertSee(__('properties.amenities.maid_room'))->assertSee(__('properties.facings.north'))
            ->assertSee('data-test="property-map-link"', false)->assertSee('"@type":"RealEstateListing"', false)
            ->assertSee('Fixture neighbour villa')->assertDontSee('Fixture rental elsewhere');
        $this->get($property->url());
        $this->assertSame(1, $property->fresh()->views);

        $this->withSession(['locale' => 'ar'])->get($property->url())->assertOk()->assertSee('الملقا')->assertSee('الرياض');
    }

    public function test_a_listed_property_offers_a_call_and_a_whatsapp_message_naming_it(): void
    {
        $property = Property::factory()->create(['title' => ['en' => 'Fixture contact villa']]);
        $sold = Property::factory()->create(['status' => 'sold']);

        $this->get($property->url())->assertOk()
            ->assertSee('href="tel:0509492070"', false)
            ->assertSee('https://wa.me/966509492070?text='.rawurlencode(__('properties.show.whatsapp_message', ['title' => 'Fixture contact villa', 'reference' => $property->reference()])), false);
        $this->get($sold->url())->assertOk()->assertDontSee('data-test="property-contact"', false);
    }

    public function test_staff_add_a_property_which_is_published_with_a_readable_address(): void
    {
        $owner = $this->staff();

        $this->actingAsStaff($owner)->get(route('admin.properties.create'))->assertOk()->assertSee('data-test="property-form"', false);
        $this->actingAsStaff($owner)->post(route('admin.properties.store'), $this->form())->assertSessionHasNoErrors();

        $property = Property::query()->sole();
        $this->assertSame('fixture-villa-in-hittin-'.$property->id, $property->slug);
        $this->assertNotNull($property->published_at);
        $this->assertSame(['parking', 'pool'], $property->amenities);
        $this->assertTrue($property->negotiable);
        $this->assertSame($owner->id, $property->created_by);
        $this->assertDatabaseHas('audit_logs', ['action' => 'properties.created']);
        $this->get($property->url())->assertOk()->assertSee('Fixture villa in Hittin');
        $this->get(route('sitemap'))->assertSee($property->url(), false);

        // Changing the English title gives it a new address; archiving takes it off the site.
        $this->actingAsStaff($owner)->put(route('admin.properties.update', $property), $this->form(['title' => ['en' => 'Fixture renamed villa'], 'status' => 'archived']))->assertSessionHasNoErrors();
        $property->refresh();
        $this->assertSame('fixture-renamed-villa-'.$property->id, $property->slug);
        auth()->logout();
        $this->get($property->url())->assertNotFound();
    }

    public function test_the_form_refuses_a_district_of_another_city_and_a_rent_without_its_period(): void
    {
        $this->actingAsStaff($this->staff())->post(route('admin.properties.store'), $this->form(['city' => 'jeddah', 'district' => 'hittin']))->assertSessionHasErrors('district');
        $this->actingAsStaff($this->staff())->post(route('admin.properties.store'), $this->form(['purpose' => 'rent']))->assertSessionHasErrors('rent_period');
        $this->actingAsStaff($this->staff())->post(route('admin.properties.store'), $this->form(['latitude' => '51.5', 'longitude' => '-0.12']))->assertSessionHasErrors(['latitude', 'longitude']);
        $this->assertSame(0, Property::query()->count());

        // A plot has no bedrooms or floor, whatever the form sends; a sale has no rent period.
        $this->actingAsStaff($this->staff())->post(route('admin.properties.store'), $this->form(['type' => 'land', 'floor' => '3', 'rent_period' => 'monthly']))->assertSessionHasNoErrors();
        $land = Property::query()->sole();
        $this->assertSame([null, null, null], [$land->bedrooms, $land->floor, $land->rent_period]);
        $this->assertSame(6, $land->bathrooms);
    }

    public function test_staff_add_order_and_remove_pictures_and_drafts_hide_them(): void
    {
        Storage::fake('media');
        $owner = $this->staff();
        $property = Property::factory()->draft()->create();

        $this->actingAsStaff($owner)->post(route('admin.properties.images.store', $property), ['images' => [UploadedFile::fake()->image('a.jpg', 800, 600), UploadedFile::fake()->image('b.png', 800, 600)]])
            ->assertSessionHas('status', 'images-added');
        [$first, $second] = $property->images()->get()->all();
        Storage::disk('media')->assertExists($first->path);

        $this->actingAsStaff($owner)->patch(route('admin.properties.images.sort', $property), ['order' => [$second->id, $first->id]]);
        $this->assertSame($second->id, $property->images()->first()->id);

        // A draft's pictures are not for visitors; staff still see them.
        auth()->logout();
        $this->get($first->url())->assertNotFound();
        $this->actingAsStaff($owner)->get($first->url())->assertOk();
        auth()->logout();
        $property->update(['status' => 'available', 'published_at' => now()->subMinute()]);
        $this->get($first->url())->assertOk();

        $this->actingAsStaff($owner)->delete(route('admin.properties.images.destroy', [$property, $first]))->assertSessionHas('status', 'image-removed');
        Storage::disk('media')->assertMissing($first->path);

        $this->actingAsStaff($owner)->delete(route('admin.properties.destroy', $property))->assertRedirect(route('admin.properties.index'));
        Storage::disk('media')->assertMissing($second->path);
        $this->assertModelMissing($property);
    }

    public function test_only_staff_who_manage_properties_reach_them(): void
    {
        Property::factory()->create(['title' => ['en' => 'Fixture listed home']]);

        $this->actingAsStaff($this->staff('support'))->get(route('admin.properties.index'))->assertForbidden();
        $this->actingAsStaff($this->staff('property_manager'))->get(route('admin.properties.index'))->assertOk()->assertSee('Fixture listed home');
        $this->actingAsStaff($this->staff('property_manager'))->get(route('admin.properties.index', ['status' => 'draft']))->assertOk()->assertDontSee('Fixture listed home');
        $this->actingAs(User::factory()->create())->get(route('admin.properties.index'))->assertForbidden();
        $this->assertTrue(Role::findByName('property_manager')->hasPermissionTo('properties.manage'));
    }

    public function test_the_maps_key_is_entered_in_integrations(): void
    {
        $this->actingAsStaff($this->staff())->withSession(['auth.password_confirmed_at' => time()])
            ->put(route('admin.integrations.secrets.save', 'google_maps_key'), ['value' => 'AIzaFixtureMapsKey_0001'])
            ->assertRedirect(route('admin.integrations.index'));

        $this->assertSame('AIzaFixtureMapsKey_0001', config('services.google_maps.key'));
        $this->get(route('admin.integrations.index'))->assertSee('data-test="integration-maps"', false)->assertDontSee('AIzaFixtureMapsKey_0001');
    }

    public function test_the_menu_leads_to_sale_rent_and_the_requests_and_guests_get_one_sign_in_button(): void
    {
        $page = $this->get('/')->assertOk()->assertSee('data-test="header-sign-in"', false)->assertSee('href="'.route('properties.index').'"', false)->getContent();
        $menu = substr($page, strpos($page, 'data-test="site-menu"'), strpos($page, 'data-test="mobile-menu"') - strpos($page, 'data-test="site-menu"'));
        foreach (['properties.sale', 'properties.rent', 'requests.wanted', 'requests.listing', 'requests.valuation', 'contact'] as $route) {
            $this->assertStringContainsString('href="'.route($route).'"', $menu);
        }
    }

    public function test_staff_write_in_one_language_and_add_services_use_condition_and_licences(): void
    {
        $manager = $this->staff('property_manager');
        $this->actingAsStaff($manager)->get(route('admin.properties.create'))->assertOk()->assertSee('data-test="language-tabs"', false)->assertSee('data-test="language-tab-ar"', false);

        $this->post(route('admin.properties.store'), $this->form(['title' => ['en' => '', 'ar' => '']]))->assertSessionHasErrors('title');
        $this->post(route('admin.properties.store'), $this->form([
            'title' => ['en' => '', 'ar' => 'فيلا تجريبية بعنوان عربي فقط'], 'description' => ['en' => '', 'ar' => 'وصف تجريبي.'],
            'usage' => 'residential', 'condition' => 'new_unoccupied', 'streets_count' => '2', 'utilities' => ['electricity', 'fiber'],
            'fal_licence' => '1100099999', 'ad_license_expires_on' => now()->addDays(5)->toDateString(),
        ]))->assertSessionHasNoErrors();

        $property = Property::query()->latest('id')->first();
        $this->assertSame(['ar' => 'فيلا تجريبية بعنوان عربي فقط'], $property->title);
        $this->assertSame(['electricity', 'fiber'], $property->utilities);
        $this->assertSame('expiring', $property->adLicenseState());

        auth()->logout();
        // The Arabic title shows on English pages too; the details and the listing's own FAL licence show.
        $this->get($property->url())->assertOk()->assertSee('فيلا تجريبية بعنوان عربي فقط')
            ->assertSee(__('properties.usages.residential'))->assertSee(__('properties.conditions.new_unoccupied'))
            ->assertSee(__('properties.utilities.fiber'))->assertSee('1100099999');
    }

    public function test_advertising_licences_that_end_soon_are_flagged_and_staff_are_alerted_each_morning(): void
    {
        Notification::fake();
        $owner = $this->staff();
        $soon = Property::factory()->create(['title' => ['en' => 'Fixture expiring licence'], 'ad_license_expires_on' => now()->addDays(3)]);
        $ended = Property::factory()->create(['title' => ['en' => 'Fixture ended licence'], 'ad_license_expires_on' => now()->subDay()]);
        Property::factory()->create(['title' => ['en' => 'Fixture valid licence'], 'ad_license_expires_on' => now()->addYear()]);
        Property::factory()->create(['title' => ['en' => 'Fixture sold old licence'], 'status' => 'sold', 'ad_license_expires_on' => now()->subYear()]);

        $this->actingAsStaff($owner)->get(route('admin.properties.index'))->assertSee('data-test="licence-attention"', false);
        $this->get(route('admin.properties.index', ['licence' => 'attention']))->assertSee('Fixture expiring licence')->assertSee('Fixture ended licence')
            ->assertDontSee('Fixture valid licence')->assertDontSee('Fixture sold old licence');

        auth()->logout(); // run by the scheduler: nobody signed in
        $this->artisan('properties:check-ad-licences')->assertSuccessful();
        Notification::assertSentTo($owner, MemberNotification::class,
            fn ($notification) => $notification->type === 'staff_ad_licences' && $notification->params['count'] === 2 && $notification->params['expired'] === 1);
        $this->assertSame([$soon->id, $ended->id], Property::query()->licenceNeedsAttention()->orderBy('id')->pluck('id')->all());
    }
}
