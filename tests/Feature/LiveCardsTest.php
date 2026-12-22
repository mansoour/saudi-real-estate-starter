<?php

namespace Tests\Feature;

use App\Models\Property;
use App\Models\PropertyRequest;
use App\Models\User;
use App\Support\RealEstateCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class LiveCardsTest extends TestCase
{
    use RefreshDatabase;

    public function test_sample_cards_are_on_by_default_and_name_listed_properties(): void
    {
        $property = Property::factory()->create(['title' => ['en' => 'Fixture villa in Al Malqa']]);
        Property::factory()->draft()->create(['title' => ['en' => 'Fixture draft flat']]);

        $this->get('/')->assertSee('data-test="activity-card"', false)->assertSee('data-sample="240000"', false);
        $samples = $this->getJson(route('live.activity'))->assertOk()->json('samples');

        $this->assertSame(['viewing_booked', 'interest_shown', 'favorite_added'], array_keys($samples['texts']));
        $this->assertSame(__('ui.live.viewing_booked', ['name' => ':name']), $samples['texts']['viewing_booked']);
        $this->assertSame([$property->localized('title', 'en')], $samples['names']);
    }

    public function test_real_cards_follow_viewings_interest_favourites_and_valuations_never_naming_who(): void
    {
        $property = Property::factory()->create(['title' => ['en' => 'Fixture duplex in Al Narjis']]);
        $since = now()->subMinute()->toIso8601String();

        PropertyRequest::factory()->create(['kind' => 'viewing', 'property_id' => $property->id, 'name' => 'Fixture Private Name']);
        PropertyRequest::factory()->create(['kind' => 'valuation', 'details' => ['type' => 'villa', 'city' => 'jeddah']]);
        PropertyRequest::factory()->create(['kind' => 'wanted']);
        User::factory()->create()->favoriteProperties()->attach($property->id);
        Cache::flush();

        $response = $this->getJson(route('live.activity', ['since' => $since]))->assertOk();
        $texts = collect($response->json('data'))->pluck('text');

        $this->assertContains(__('ui.live.viewing_booked', ['name' => 'Fixture duplex in Al Narjis']), $texts);
        $this->assertContains(__('ui.live.favorite_added', ['name' => 'Fixture duplex in Al Narjis']), $texts);
        $this->assertContains(__('ui.live.valuation_requested', ['name' => app(RealEstateCatalog::class)->cityName('jeddah')]), $texts);
        $this->assertCount(3, $texts, 'a wanted request makes no card');
        $response->assertDontSee('Fixture Private Name');
    }
}
