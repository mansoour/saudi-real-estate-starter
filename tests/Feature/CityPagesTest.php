<?php

namespace Tests\Feature;

use App\Models\City;
use App\Models\Property;
use App\Support\RealEstateCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Properties by city and district, and the home page search that finds them. Fictional
 * properties (test data).
 */
class CityPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_cities_list_their_districts_and_properties_and_districts_have_pages(): void
    {
        Property::factory()->create(['title' => ['en' => 'Fixture Malqa villa'], 'city' => 'riyadh', 'district' => 'al_malqa']);
        Property::factory()->forRent()->create(['title' => ['en' => 'Fixture Hittin flat'], 'city' => 'riyadh', 'district' => 'hittin']);
        Property::factory()->create(['title' => ['en' => 'Fixture Jeddah home'], 'city' => 'jeddah', 'district' => 'al_shati']);
        Property::factory()->draft()->create(['title' => ['en' => 'Fixture draft'], 'city' => 'riyadh', 'district' => 'al_malqa']);

        $this->get(route('cities.index'))->assertOk()->assertSee('data-test="city-card-riyadh"', false)->assertSee(asset('images/cities/riyadh.webp'), false);

        $this->get(route('cities.show', 'riyadh'))->assertOk()->assertSee('data-test="city-districts"', false)
            ->assertSee('Fixture Malqa villa')->assertSee('Fixture Hittin flat')->assertDontSee('Fixture Jeddah home')->assertDontSee('Fixture draft')
            ->assertSee(route('cities.district', ['riyadh', 'al_malqa']), false);
        $this->get(route('cities.show', ['riyadh', 'purpose' => 'rent']))->assertSee('Fixture Hittin flat')->assertDontSee('Fixture Malqa villa');
        $this->get(route('cities.district', ['riyadh', 'al_malqa']))->assertOk()->assertSee('Fixture Malqa villa')->assertDontSee('Fixture Hittin flat');

        $this->get(route('cities.show', 'atlantis'))->assertNotFound();
        $this->get(route('cities.district', ['riyadh', 'al_shati']))->assertNotFound();

        // A switched-off city has no page; the sitemap lists the others.
        City::query()->where('code', 'jeddah')->update(['is_active' => false]);
        RealEstateCatalog::forget();
        $this->get(route('cities.show', 'jeddah'))->assertNotFound();
        $this->get(route('sitemap'))->assertSee(route('cities.district', ['riyadh', 'al_malqa']), false)->assertDontSee(route('cities.show', 'jeddah'), false);
    }

    public function test_the_home_search_offers_buy_or_rent_and_typable_places_types_and_prices(): void
    {
        $page = $this->get('/')->assertOk()
            ->assertSee('data-test="search-purpose-sale"', false)->assertSee('data-test="search-purpose-rent"', false)
            ->assertSee('data-test="combo-location"', false)->assertSee('data-test="combo-type"', false)->assertSee('data-test="combo-price-all"', false)->assertSee('data-test="combo-price-rent"', false)
            ->getContent();
        // A district carries its city and both names, so typing either language finds it.
        $this->assertStringContainsString('al_malqa', $page);
        $this->assertSame('Al Malqa الملقا', app(RealEstateCatalog::class)->searchWords('district', 'al_malqa', 'riyadh'));

        // What the search sends is what the list understands.
        Property::factory()->create(['title' => ['en' => 'Fixture searched villa'], 'city' => 'riyadh', 'district' => 'al_malqa', 'type' => 'villa', 'price' => 1500000]);
        Property::factory()->forRent()->create(['title' => ['en' => 'Fixture other flat'], 'city' => 'riyadh', 'district' => 'al_malqa']);
        $this->get(route('properties.index', ['purpose' => 'sale', 'city' => 'riyadh', 'district' => 'al_malqa', 'type' => 'villa', 'min_price' => 1000000, 'max_price' => 2000000]))
            ->assertSee('Fixture searched villa')->assertDontSee('Fixture other flat');
    }
}
