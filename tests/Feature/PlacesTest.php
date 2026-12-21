<?php

namespace Tests\Feature;

use App\Models\City;
use App\Models\Property;
use App\Models\PropertyType;
use App\Support\RealEstateCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ActsAsStaff;
use Tests\TestCase;

/**
 * Property types, cities and districts managed by staff, and every list that offers them.
 * Fictional names (test data).
 */
class PlacesTest extends TestCase
{
    use ActsAsStaff, RefreshDatabase;

    public function test_staff_add_rename_switch_off_and_delete_property_types(): void
    {
        $manager = $this->staff('property_manager');
        $this->actingAsStaff($manager)->get(route('admin.property-types.index'))->assertOk()->assertSee('data-test="type-row"', false);

        $this->post(route('admin.property-types.store'), ['code' => 'fixture_loft', 'name' => ['en' => 'Fixture loft', 'ar' => 'لوفت تجريبي'], 'sort_order' => 1, 'is_active' => '1', 'has_rooms' => '1'])
            ->assertRedirect(route('admin.property-types.index'));
        $this->post(route('admin.property-types.store'), ['code' => 'Bad Code', 'name' => ['en' => 'X']])->assertSessionHasErrors('code');
        $this->post(route('admin.property-types.store'), ['code' => 'villa', 'name' => ['en' => 'X']])->assertSessionHasErrors('code');

        auth()->logout();
        $this->get('/')->assertSee('Fixture loft');
        $this->get(route('properties.index'))->assertSee('<option value="fixture_loft"', false);
        $this->get(route('properties.index', ['type' => 'fixture_loft']))->assertOk();

        // Used by a property: renamed everywhere, switched off from choices, but not deletable.
        $type = PropertyType::query()->where('code', 'fixture_loft')->sole();
        $property = Property::factory()->create(['type' => 'fixture_loft', 'title' => ['en' => 'Fixture loft listing']]);
        $this->actingAsStaff($manager)->put(route('admin.property-types.update', $type), ['name' => ['en' => 'Fixture penthouse'], 'sort_order' => 1])->assertRedirect();
        auth()->logout();
        $this->get(route('properties.index'))->assertDontSee('<option value="fixture_loft"', false)->assertSee('Fixture loft listing');
        $this->get($property->url())->assertSee('Fixture penthouse');
        $this->actingAsStaff($manager)->delete(route('admin.property-types.destroy', $type))->assertSessionHas('status', 'in-use');
        $this->assertModelExists($type);

        $property->delete();
        $this->delete(route('admin.property-types.destroy', $type))->assertSessionHas('status', 'deleted');
        $this->assertModelMissing($type);
        $this->assertNotContains('fixture_loft', app(RealEstateCatalog::class)->allTypeCodes());
    }

    public function test_staff_manage_cities_and_districts_and_the_forms_follow(): void
    {
        $manager = $this->staff('property_manager');
        $this->actingAsStaff($manager)->get(route('admin.cities.index'))->assertOk()->assertSee('data-test="city-row"', false);
        $this->actingAsStaff($this->staff('content_editor'))->get(route('admin.cities.index'))->assertForbidden();

        $this->actingAsStaff($manager)->post(route('admin.cities.store'), ['code' => 'fixture_city', 'name' => ['en' => 'Fixture City', 'ar' => 'مدينة تجريبية'], 'is_active' => '1']);
        $city = City::query()->where('code', 'fixture_city')->sole();
        $this->post(route('admin.cities.districts.store', $city), ['code' => 'fixture_north', 'name' => ['en' => 'Fixture North'], 'is_active' => '1'])->assertRedirect();

        $this->assertSame([['code' => 'fixture_north', 'name' => 'Fixture North']], app(RealEstateCatalog::class)->districtsByCity()['fixture_city']);
        auth()->logout();
        $this->get(route('requests.wanted'))->assertSee('Fixture City')->assertSee('Fixture North');
        $this->post(route('requests.wanted.store'), ['name' => 'Fixture Visitor', 'phone' => '0551234567', 'purpose' => 'sale', 'type' => 'villa', 'city' => 'fixture_city', 'district' => 'fixture_north'])->assertSessionHasNoErrors();

        // In use: the city cannot be deleted, a district nobody uses can.
        $district = $city->districts()->sole();
        $this->actingAsStaff($manager)->post(route('admin.cities.districts.store', $city), ['code' => 'fixture_north', 'name' => ['en' => 'Again']])->assertSessionHasErrors('code');
        $this->actingAsStaff($manager)->delete(route('admin.cities.destroy', $city))->assertSessionHas('status', 'in-use');
        $this->delete(route('admin.districts.destroy', $district))->assertSessionHas('status', 'in-use');
        $this->put(route('admin.cities.update', $city), ['name' => ['en' => 'Fixture City'], 'sort_order' => 0])->assertRedirect();
        $this->assertNotContains('fixture_city', app(RealEstateCatalog::class)->cityCodes(), 'switched off (the box was left unticked)');
    }
}
