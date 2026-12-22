<?php

namespace Tests\Feature;

use App\Models\Property;
use App\Models\PropertyRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * The member's area: the heart on properties, their favourites and requests (/app), and forms
 * filled in with what the account already knows. Fictional people and properties (test data).
 */
class MemberAreaTest extends TestCase
{
    use RefreshDatabase;

    public function test_members_keep_properties_with_the_heart_and_visitors_are_asked_to_sign_in(): void
    {
        $property = Property::factory()->create(['title' => ['en' => 'Fixture kept villa']]);
        $this->get(route('properties.index'))->assertSee('data-test="favorite-sign-in"', false);
        $this->post(route('properties.favorite', $property))->assertRedirect(route('login'));

        $member = User::factory()->create();
        $this->actingAs($member)->get($property->url())->assertSee('data-test="favorite-button"', false)->assertSee('aria-pressed="false"', false);
        $this->postJson(route('properties.favorite', $property))->assertOk()->assertJsonPath('data.favorite', true);
        $this->get(route('properties.index'))->assertSee('is-kept', false);
        $this->post(route('properties.favorite', $property))->assertRedirect()->assertSessionHas('status', 'favorite-removed');
        $this->assertSame(0, $member->favoriteProperties()->count());

        $this->postJson(route('properties.favorite', Property::factory()->draft()->create()))->assertNotFound();
    }

    public function test_the_app_lists_only_the_members_own_favourites_and_requests(): void
    {
        $member = User::factory()->create();
        $other = User::factory()->create();
        $kept = Property::factory()->create(['title' => ['en' => 'Fixture kept villa']]);
        $member->favoriteProperties()->attach($kept);
        $other->favoriteProperties()->attach(Property::factory()->create(['title' => ['en' => 'Fixture other villa']]));
        $mine = PropertyRequest::factory()->create(['user_id' => $member->id, 'kind' => 'viewing', 'property_id' => $kept->id, 'status' => 'in_progress', 'staff_note' => 'Fixture private note']);
        PropertyRequest::factory()->create(['user_id' => $other->id]);
        PropertyRequest::factory()->create(['user_id' => null]);

        $this->getJson('/api/v1/favorites')->assertUnauthorized();
        Sanctum::actingAs($member);

        $this->getJson('/api/v1/favorites')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', 'Fixture kept villa')->assertJsonPath('data.0.url', $kept->url());
        $requests = $this->getJson('/api/v1/requests')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.reference', $mine->reference())->assertJsonPath('data.0.status', 'in_progress')
            ->assertJsonPath('data.0.property.title', 'Fixture kept villa');
        $this->assertStringNotContainsString('Fixture private note', $requests->getContent());

        $this->getJson('/api/v1/dashboard')->assertOk()->assertJsonPath('data.favorites.count', 1)->assertJsonPath('data.requests.count', 1)->assertJsonPath('data.requests.open', 1);

        $this->deleteJson('/api/v1/favorites/'.$kept->id)->assertNoContent();
        $this->assertSame(0, $member->favoriteProperties()->count());
        $this->assertSame(1, $other->favoriteProperties()->count());
    }

    public function test_a_member_opens_their_own_request_with_its_details_and_the_replies_sent_to_them(): void
    {
        $member = User::factory()->create();
        $item = PropertyRequest::factory()->create([
            'user_id' => $member->id, 'kind' => 'wanted', 'message' => 'Fixture my message',
            'details' => ['purpose' => 'rent', 'type' => 'apartment', 'city' => 'riyadh', 'bedrooms' => 3],
            'staff_note' => 'Fixture private note',
        ]);
        $item->record('created');
        $item->record('note');
        $item->record('status', ['action' => 'start', 'message' => 'Fixture reply to member', 'notified' => true]);
        $item->record('status', ['action' => 'complete', 'message' => 'Fixture internal message']);
        $other = PropertyRequest::factory()->create(['user_id' => User::factory()->create()->id]);

        Sanctum::actingAs($member);
        $response = $this->getJson('/api/v1/requests/'.$item->id)->assertOk()
            ->assertJsonPath('data.reference', $item->reference())
            ->assertJsonPath('data.message', 'Fixture my message')
            ->assertJsonPath('data.events.0.type', 'created')
            ->assertJsonPath('data.events.1.message', 'Fixture reply to member')
            ->assertJsonCount(3, 'data.events');
        $this->assertContains(__('requests.fields.type'), array_column($response->json('data.details'), 'label'));
        // Staff notes, and messages never sent to the member, stay out.
        $this->assertStringNotContainsString('Fixture private note', $response->getContent());
        $this->assertStringNotContainsString('Fixture internal message', $response->getContent());

        $this->getJson('/api/v1/requests/'.$other->id)->assertNotFound()->assertJsonPath('error.code', 'not_found');
    }

    public function test_requests_sent_while_signed_in_are_prefilled_and_land_in_the_members_area(): void
    {
        Mail::fake();
        $member = User::factory()->create(['name' => 'Fixture Member', 'email' => 'member@example.test', 'phone' => '+966551112222']);
        $property = Property::factory()->create();

        foreach ([route('requests.wanted'), route('requests.listing'), route('requests.valuation'), $property->url()] as $url) {
            $this->actingAs($member)->get($url)->assertSee('value="Fixture Member"', false)->assertSee('value="+966551112222"', false)->assertSee('value="member@example.test"', false);
        }

        $this->post(route('properties.requests.store', $property), ['kind' => 'interest', 'name' => 'Fixture Member', 'phone' => '+966551112222'])->assertSessionHasNoErrors();
        $this->assertSame($member->id, PropertyRequest::query()->sole()->user_id);
    }

    public function test_the_app_no_longer_offers_tasks_or_the_questionnaire(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $this->getJson('/api/v1/tasks')->assertNotFound();
        $this->getJson('/api/v1/onboarding')->assertNotFound();
        $this->getJson('/api/v1/me')->assertJsonMissingPath('data.features.tasks');
    }
}
