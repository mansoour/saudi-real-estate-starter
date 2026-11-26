<?php

namespace Tests\Feature\Store;

use App\Models\CustomerAddress;
use App\Models\Product;
use App\Models\ShippingZone;
use App\Models\User;
use App\Services\Account\DataExportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** A member's saved addresses: kept in their account, offered and kept at checkout. All fictional. */
class AddressBookTest extends TestCase
{
    use RefreshDatabase;

    private User $member;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $zone = ShippingZone::query()->create(['name' => ['en' => 'Saudi Arabia'], 'countries' => ['SA']]);
        $zone->methods()->create(['name' => ['en' => 'Standard'], 'rate_type' => 'flat', 'price' => 20, 'cod_allowed' => true]);
        $this->member = User::factory()->create();
    }

    public function test_a_member_keeps_addresses_with_one_default(): void
    {
        $this->actingAs($this->member)->post(route('addresses.store'), $this->fields(['label' => 'Home', 'phone' => '0500000003']))->assertRedirect(route('addresses.index'));
        $home = CustomerAddress::query()->sole();
        $this->assertTrue($home->is_default, 'the first address is the default');
        $this->assertSame('+966500000003', $home->phone);

        $this->post(route('addresses.store'), $this->fields(['label' => 'Work', 'street' => '9 Fictional Avenue', 'is_default' => '1']));
        $work = CustomerAddress::query()->where('label', 'Work')->sole();
        $this->assertSame([false, true], [$home->refresh()->is_default, $work->is_default]);

        $this->post(route('addresses.default', $home));
        $this->assertSame([true, false], [$home->refresh()->is_default, $work->refresh()->is_default]);

        $this->put(route('addresses.update', $home), $this->fields(['label' => 'Home', 'city' => 'Jeddah']))->assertRedirect();
        $this->assertSame('Jeddah', $home->refresh()->city);

        // The default deleted: the other one takes its place.
        $this->delete(route('addresses.destroy', $home));
        $this->assertSame([false, true], [CustomerAddress::query()->whereKey($home->id)->exists(), $work->refresh()->is_default]);
        $this->get(route('addresses.index'))->assertOk()->assertSee('9 Fictional Avenue');
    }

    public function test_an_address_is_only_its_owners(): void
    {
        $address = CustomerAddress::factory()->for($this->member)->default()->create();
        $other = User::factory()->create();

        $this->actingAs($other)->put(route('addresses.update', $address), $this->fields())->assertNotFound();
        $this->actingAs($other)->delete(route('addresses.destroy', $address))->assertNotFound();
        $this->actingAs($other)->post(route('addresses.default', $address))->assertNotFound();
        $this->actingAs($other)->get(route('addresses.index'))->assertOk()->assertDontSee($address->street);
        $this->assertTrue($address->refresh()->exists);
    }

    public function test_only_countries_the_store_ships_to_are_kept(): void
    {
        $this->actingAs($this->member)->post(route('addresses.store'), $this->fields(['country' => 'FR']))->assertSessionHasErrors('country');

        $this->assertSame(0, CustomerAddress::query()->count());
    }

    public function test_checkout_offers_saved_addresses_and_keeps_a_new_one_once(): void
    {
        $saved = CustomerAddress::factory()->for($this->member)->default()->create(['street' => '7 Saved Street', 'city' => 'Dammam']);
        $product = Product::factory()->create(['price' => 100, 'stock' => 10]);
        $this->actingAs($this->member)->post(route('cart.add'), ['product_id' => $product->id]);

        $this->get(route('store.checkout'))->assertOk()->assertSee('data-test="saved-addresses"', false)->assertSee('value="7 Saved Street"', false);

        $this->order($product, ['street' => '12 New Street', 'city' => 'Riyadh']);
        $this->order($product, ['street' => '12  new street', 'city' => 'riyadh']);
        $this->order($product, ['street' => '30 Other Street', 'city' => 'Riyadh'], save: false);

        $this->assertSame(['7 Saved Street', '12 New Street'], CustomerAddress::query()->where('user_id', $this->member->id)->orderBy('id')->pluck('street')->all());
        $this->assertTrue($saved->refresh()->is_default);
    }

    public function test_saved_addresses_are_in_the_members_data_export(): void
    {
        CustomerAddress::factory()->for($this->member)->default()->create(['street' => '5 Export Street']);

        $export = app(DataExportService::class)->export($this->member);

        $this->assertSame('5 Export Street', $export['addresses'][0]['street']);
    }

    /**
     * @param  array<string, string>  $overrides
     * @return array<string, string>
     */
    private function fields(array $overrides = []): array
    {
        return ['country' => 'SA', 'city' => 'Riyadh', 'street' => '1 Fictional Street', 'building' => '10', ...$overrides];
    }

    /** @param  array<string, string>  $address */
    private function order(Product $product, array $address, bool $save = true): void
    {
        $this->post(route('cart.add'), ['product_id' => $product->id]);
        $this->post(route('store.checkout.place'), [
            'name' => 'Fictional Member', 'email' => $this->member->email, 'phone' => '0500000004', 'ships' => 1,
            'address' => ['country' => 'SA', ...$address],
            'shipping_method_id' => ShippingZone::query()->first()->methods()->first()->id,
            'payment_method' => 'cod', 'terms' => 1, 'save_address' => $save ? '1' : '0',
        ])->assertRedirect();
    }
}
