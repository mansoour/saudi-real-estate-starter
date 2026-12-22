<?php

namespace Tests\Feature;

use App\Mail\PropertyRequestReceivedMail;
use App\Models\Property;
use App\Models\PropertyRequest;
use App\Models\RequestForm;
use App\Notifications\MemberNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\ActsAsStaff;
use Tests\TestCase;

/**
 * Visitors' requests (a viewing or interest on a property's page, a property wanted, a property
 * to list, a valuation) and staff following them up in Admin > Requests. Fictional people and
 * properties (test data).
 */
class PropertyRequestsTest extends TestCase
{
    use ActsAsStaff, RefreshDatabase;

    /** @return array<string, mixed> */
    private function contact(array $overrides = []): array
    {
        return array_replace(['name' => 'Fixture Visitor', 'phone' => '0551234567', 'email' => 'visitor@example.test', 'message' => 'A fictional request.'], $overrides);
    }

    public function test_a_visitor_books_a_viewing_on_a_property_and_staff_and_the_visitor_hear_of_it(): void
    {
        Notification::fake();
        Mail::fake();
        $owner = $this->staff();
        $manager = $this->staff('property_manager');
        $editor = $this->staff('content_editor');
        $property = Property::factory()->create(['title' => ['en' => 'Fixture villa for viewing']]);

        $this->get($property->url())->assertOk()->assertSee(route('properties.requests.store', $property), false);

        $this->post(route('properties.requests.store', $property), $this->contact([
            'kind' => 'viewing', 'preferred_date' => now()->addDays(2)->toDateString(), 'preferred_time' => 'evening',
        ]))->assertRedirect($property->url().'#request')->assertSessionHas('status', 'request-sent');

        $request = PropertyRequest::query()->sole();
        $this->assertSame(['viewing', 'new', $property->id, '+966551234567', 'evening'], [$request->kind, $request->status, $request->property_id, $request->phone, $request->preferred_time]);
        $this->assertNull($request->details);

        Notification::assertSentTo([$owner, $manager], MemberNotification::class, fn ($n) => $n->type === 'staff_property_request');
        Notification::assertNotSentTo($editor, MemberNotification::class);
        Mail::assertQueued(PropertyRequestReceivedMail::class, fn ($mail) => $mail->hasTo('visitor@example.test') && $mail->request->is($request));

        // The confirmation names the request and the property.
        $this->assertStringContainsString($request->reference(), (new PropertyRequestReceivedMail($request))->render());
        $this->get($property->url())->assertSee($request->reference());
    }

    public function test_requests_are_checked_and_sold_properties_take_none(): void
    {
        Mail::fake();
        $property = Property::factory()->create();

        $this->post(route('properties.requests.store', $property), $this->contact(['kind' => 'viewing', 'phone' => '12345']))->assertSessionHasErrors('phone');
        $this->post(route('properties.requests.store', $property), $this->contact(['kind' => 'viewing', 'preferred_date' => now()->subDay()->toDateString()]))->assertSessionHasErrors('preferred_date');
        $this->post(route('properties.requests.store', $property), $this->contact(['kind' => 'valuation']))->assertSessionHasErrors('kind');
        $this->post(route('properties.requests.store', $property), $this->contact(['kind' => 'interest', 'website' => 'http://spam.example']))->assertSessionHasErrors('website');
        $this->post(route('requests.wanted.store'), $this->contact(['purpose' => 'sale', 'type' => 'villa', 'city' => 'jeddah', 'district' => 'hittin']))->assertSessionHasErrors('district');
        $this->post(route('requests.wanted.store'), $this->contact(['purpose' => 'sale', 'type' => 'villa', 'city' => 'riyadh', 'budget_min' => '900000', 'budget_max' => '500000']))->assertSessionHasErrors('budget_max');
        $this->assertSame(0, PropertyRequest::query()->count());

        // Interest needs no email; no email means no confirmation.
        $this->post(route('properties.requests.store', $property), $this->contact(['kind' => 'interest', 'email' => '']))->assertSessionHasNoErrors();
        Mail::assertNothingQueued();

        $sold = Property::factory()->create(['status' => 'sold']);
        $this->get($sold->url())->assertOk()->assertDontSee(route('properties.requests.store', $sold), false)->assertSee(route('requests.wanted'), false);
        $this->post(route('properties.requests.store', $sold), $this->contact(['kind' => 'interest']))->assertNotFound();
    }

    public function test_wanted_and_valuation_pages_keep_what_the_request_is_about(): void
    {
        Mail::fake();

        $this->get(route('requests.wanted'))->assertOk()->assertSee(__('requests.wanted.title'));
        $this->post(route('requests.wanted.store'), $this->contact([
            'purpose' => 'rent', 'type' => 'apartment', 'city' => 'riyadh', 'district' => 'al_malqa', 'budget_max' => '80000', 'bedrooms' => '3', 'status' => 'completed',
        ]))->assertRedirect(route('requests.wanted'))->assertSessionHas('status', 'request-sent');

        $wanted = PropertyRequest::query()->sole();
        $this->assertSame(['purpose' => 'rent', 'type' => 'apartment', 'city' => 'riyadh', 'district' => 'al_malqa', 'budget_max' => '80000', 'bedrooms' => '3'], $wanted->details);
        $this->assertSame('new', $wanted->status, 'a visitor cannot set the status');

        $this->get(route('requests.valuation'))->assertOk()->assertSee(__('requests.valuation.title'));
        $this->post(route('requests.valuation.store'), $this->contact(['type' => 'villa', 'city' => 'riyadh']))->assertSessionHasErrors('reason');
        $this->post(route('requests.valuation.store'), $this->contact(['type' => 'villa', 'city' => 'riyadh', 'reason' => 'inheritance', 'area' => '600']))->assertSessionHasNoErrors();
        $this->assertSame('inheritance', PropertyRequest::query()->where('kind', 'valuation')->sole()->detail('reason'));
    }

    public function test_an_owners_full_listing_waits_as_a_draft_until_property_staff_approve_it(): void
    {
        Storage::fake('media');
        Mail::fake();

        $this->get(route('requests.listing'))->assertOk()->assertSee('name="photos[]"', false)
            ->assertSee('data-test="listing-details"', false)->assertSee('name="amenities[]"', false)->assertSee('name="fal_licence"', false);
        $this->post(route('requests.listing.store'), $this->contact([
            'purpose' => 'rent', 'type' => 'villa', 'city' => 'riyadh', 'district' => 'hittin', 'title' => 'Fixture corner villa', 'price' => '180000', 'rent_period' => 'yearly',
            'negotiable' => '1', 'area' => '500', 'bedrooms' => '5', 'living_rooms' => '2', 'street_width' => '20', 'streets_count' => '2', 'facing' => 'north',
            'furnishing' => 'furnished', 'condition' => 'used', 'amenities' => ['parking', 'garden'], 'utilities' => ['water'], 'ad_license' => '7100012345', 'fal_licence' => '1200012345',
            'photos' => [UploadedFile::fake()->image('front.jpg', 800, 600), UploadedFile::fake()->image('garden.jpg', 800, 600)],
        ]))->assertSessionHasNoErrors()->assertRedirect(route('requests.listing'));

        $request = PropertyRequest::query()->sole();
        $this->assertCount(2, $request->images);
        // Owners' pictures are for staff only.
        $this->get($request->images[0]->url())->assertRedirect();

        // A draft property with everything the owner entered, not on the site.
        $property = Property::query()->sole();
        $this->assertSame([$property->id, 'draft', 'rent', 'yearly', true, 2, 'north', ['parking', 'garden'], ['water'], '1200012345', 2],
            [$request->listed_property_id, $property->status, $property->purpose, $property->rent_period, $property->negotiable, $property->streets_count, $property->facing, $property->amenities, $property->utilities, $property->fal_licence, $property->images()->count()]);
        $this->assertSame('Fixture corner villa', $property->title['en']);
        $this->get(route('properties.index'))->assertDontSee('Fixture corner villa');

        // Support staff see it waiting; only staff who manage properties approve it.
        $support = $this->staff('support');
        $this->actingAsStaff($support)->get(route('admin.requests.show', $request))->assertOk()->assertSee('data-test="listing-awaiting"', false)->assertDontSee('data-test="listing-approve"', false);
        $this->actingAsStaff($support)->post(route('admin.requests.action', $request), ['action' => 'approve_listing'])->assertNotFound();
        $this->actingAsStaff($support)->post(route('admin.requests.convert', $request))->assertForbidden();

        $manager = $this->staff('property_manager');
        $this->actingAsStaff($manager)->get(route('admin.requests.show', $request))->assertSee('data-test="listing-approve"', false)->assertSee('data-test="page-preloader"', false);
        $this->actingAsStaff($manager)->post(route('admin.requests.action', $request), ['action' => 'approve_listing'])->assertRedirect();
        $this->assertSame(['available', 'completed'], [$property->fresh()->status, $request->fresh()->status]);
        $this->assertNotNull($property->fresh()->published_at);
        auth()->logout();
        $this->get(route('properties.index'))->assertSee('Fixture corner villa');

        // Once listed, nothing is left to approve or convert.
        $this->actingAsStaff($manager)->post(route('admin.requests.action', $request), ['action' => 'approve_listing'])->assertNotFound();
        $this->actingAsStaff($manager)->post(route('admin.requests.convert', $request))->assertNotFound();
    }

    public function test_listings_can_go_up_without_review_once_free_or_once_paid(): void
    {
        Storage::fake('media');
        Mail::fake();
        $listing = fn (string $title) => $this->contact(['purpose' => 'sale', 'type' => 'villa', 'city' => 'riyadh', 'title' => $title, 'price' => '1500000']);
        RequestForm::query()->where('key', 'listing')->sole()->update(['auto_publish' => true]);

        $this->post(route('requests.listing.store'), $listing('Fixture free listing'))->assertSessionHasNoErrors();
        $this->assertSame('available', Property::query()->sole()->status);

        RequestForm::query()->where('key', 'listing')->sole()->update(['payment_mode' => 'full', 'payment_amount' => 100]);
        $this->post(route('requests.listing.store'), $listing('Fixture paid listing'));
        $request = PropertyRequest::query()->latest('id')->first();
        $this->assertSame(['draft', 'pending'], [$request->listedProperty->status, $request->payment_status]);

        $this->actingAsStaff($this->staff())->post(route('admin.requests.action', $request), ['action' => 'mark_paid', 'amount' => '100'])->assertRedirect();
        $this->assertSame('available', $request->listedProperty->fresh()->status);
    }

    public function test_staff_follow_up_requests_by_kind_and_status(): void
    {
        Storage::fake('media');
        $viewing = PropertyRequest::factory()->create(['kind' => 'viewing', 'name' => 'Fixture Viewer', 'details' => null, 'property_id' => Property::factory()->create()->id]);
        $wanted = PropertyRequest::factory()->create(['name' => 'Fixture Seeker']);
        $done = PropertyRequest::factory()->create(['name' => 'Fixture Finished', 'status' => 'completed']);

        $this->actingAsStaff($this->staff('content_editor'))->get(route('admin.requests.index'))->assertForbidden();

        $manager = $this->staff('property_manager');
        $this->actingAsStaff($manager)->get(route('admin.dashboard'))->assertSee(route('admin.requests.index'), false);
        $this->actingAsStaff($manager)->get(route('admin.requests.index'))->assertOk()
            ->assertSee('Fixture Viewer')->assertSee('Fixture Seeker')->assertDontSee('Fixture Finished')
            // Status tabs with their counts: two open, one completed, three in all.
            ->assertViewHas('statusCounts', fn (array $counts) => $counts['open'] === 2 && $counts['completed'] === 1 && $counts['all'] === 3)
            ->assertSee('data-test="request-status-completed"', false);
        $this->actingAsStaff($manager)->get(route('admin.requests.index', ['kind' => 'viewing']))->assertSee('Fixture Viewer')->assertDontSee('Fixture Seeker');
        $this->actingAsStaff($manager)->get(route('admin.requests.index', ['status' => 'completed']))->assertSee('Fixture Finished')->assertDontSee('Fixture Seeker');
        $this->actingAsStaff($manager)->get(route('admin.requests.index', ['q' => $wanted->reference()]))->assertSee('Fixture Seeker')->assertDontSee('Fixture Viewer');
        $this->actingAsStaff($manager)->get(route('admin.requests.index', ['q' => '0500000001']))->assertSee('Fixture Seeker');

        $this->actingAsStaff($manager)->get(route('admin.requests.show', $wanted))->assertOk()
            ->assertSee('tel:+966500000001', false)->assertSee('https://wa.me/966500000001', false);

        $this->actingAsStaff($manager)->put(route('admin.requests.update', $wanted), ['assigned_to' => $manager->id, 'staff_note' => 'Called; sent three villas.'])
            ->assertRedirect(route('admin.requests.show', $wanted));
        $this->post(route('admin.requests.action', $wanted), ['action' => 'complete'])->assertRedirect(route('admin.requests.show', $wanted));
        $wanted->refresh();
        $this->assertSame(['completed', $manager->id, 'Called; sent three villas.'], [$wanted->status, $wanted->assigned_to, $wanted->staff_note]);
        $this->assertNotNull($wanted->handled_at);

        $this->actingAsStaff($manager)->delete(route('admin.requests.destroy', $done))->assertRedirect(route('admin.requests.index'));
        $this->assertModelMissing($done);
        $this->assertModelExists($viewing);
    }
}
