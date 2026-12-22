<?php

namespace Tests\Feature;

use App\Models\Property;
use App\Models\PropertyRequest;
use App\Models\RequestForm;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\ActsAsStaff;
use Tests\TestCase;

/**
 * Staff decide how each request form works: shown or not, sign-in required, a payment, and their
 * own questions. Fictional people and properties (test data).
 */
class RequestFormsTest extends TestCase
{
    use ActsAsStaff, RefreshDatabase;

    /** @return array<string, mixed> */
    private function contact(array $overrides = []): array
    {
        return array_replace(['name' => 'Fixture Visitor', 'phone' => '0551234567'], $overrides);
    }

    /** @param array<string, mixed> $changes */
    private function save(string $key, array $changes): void
    {
        $form = RequestForm::query()->where('key', $key)->sole();
        $this->actingAsStaff($this->staff('property_manager'))->put(route('admin.request-forms.update', $form), array_replace(
            ['is_enabled' => '1', 'requires_login' => '0', 'payment_mode' => 'none', 'payment_amount' => ''], $changes,
        ))->assertSessionHasNoErrors();
        auth()->logout();
    }

    public function test_a_switched_off_form_disappears_from_every_page(): void
    {
        Mail::fake();
        $property = Property::factory()->create();
        $this->actingAsStaff($this->staff('property_manager'))->get(route('admin.request-forms.index'))->assertOk()->assertSee('data-test="request-form-wanted"', false);
        auth()->logout();

        $this->save('wanted', ['is_enabled' => '0']);
        $this->save('property', ['is_enabled' => '0']);

        $this->get(route('requests.wanted'))->assertNotFound();
        $this->get('/')->assertDontSee(route('requests.wanted'), false)->assertSee(route('requests.valuation'), false);
        $this->get($property->url())->assertOk()->assertDontSee('data-test="property-interest"', false);
        $this->post(route('properties.requests.store', $property), $this->contact(['kind' => 'interest']))->assertNotFound();
        $this->assertSame(0, PropertyRequest::query()->count());
    }

    public function test_a_form_can_require_an_account(): void
    {
        Mail::fake();
        $this->save('valuation', ['requires_login' => '1']);

        $this->get(route('requests.valuation'))->assertOk()->assertSee('data-test="request-sign-in"', false)->assertDontSee('name="reason"', false);
        $this->post(route('requests.valuation.store'), $this->contact(['type' => 'villa', 'city' => 'riyadh', 'reason' => 'sale']))->assertRedirect(route('login'));
        $this->assertSame(0, PropertyRequest::query()->count());

        $member = User::factory()->create();
        $this->actingAs($member)->get(route('requests.valuation'))->assertSee('name="reason"', false);
        $this->post(route('requests.valuation.store'), $this->contact(['type' => 'villa', 'city' => 'riyadh', 'reason' => 'sale']))->assertSessionHasNoErrors();
        $this->assertSame($member->id, PropertyRequest::query()->sole()->user_id);
    }

    public function test_a_paid_form_leads_to_its_payment_page_and_staff_mark_it_paid(): void
    {
        Mail::fake();
        $this->save('valuation', ['payment_mode' => 'deposit', 'payment_amount' => '500']);
        $this->get(route('requests.valuation'))->assertSee('data-test="request-pricing"', false)->assertSee('500');

        $member = User::factory()->create();
        $response = $this->actingAs($member)->post(route('requests.valuation.store'), $this->contact(['type' => 'villa', 'city' => 'riyadh', 'reason' => 'sale']));
        $request = PropertyRequest::query()->sole();
        $this->assertSame(['pending', 'deposit', '500.00'], [$request->payment_status, $request->payment_mode, $request->payment_amount]);
        $response->assertRedirect($request->paymentUrl());

        $this->get($request->paymentUrl())->assertOk()->assertSee('data-test="payment-soon"', false)->assertSee('500');
        $this->get(route('requests.payment', $request))->assertForbidden();
        $this->getJson('/api/v1/requests')->assertJsonPath('data.0.payment.status', 'pending');

        $this->actingAsStaff($this->staff('property_manager'))->post(route('admin.requests.action', $request), ['action' => 'mark_paid', 'amount' => '500', 'reference' => 'TRX-1'])->assertRedirect();
        $this->assertSame('paid', $request->fresh()->payment_status);
    }

    public function test_staff_add_their_own_questions_and_answers_keep_their_wording(): void
    {
        Mail::fake();
        $this->save('wanted', ['fields' => [
            ['key' => '', 'label' => ['en' => 'Fixture move-in month', 'ar' => 'شهر الانتقال'], 'type' => 'select', 'required' => '1', 'options' => "January | يناير\nJune | يونيو"],
            ['key' => '', 'label' => ['en' => 'Fixture pets?', 'ar' => ''], 'type' => 'checkbox', 'required' => '0'],
        ]]);
        $this->actingAsStaff($this->staff('property_manager'))->put(route('admin.request-forms.update', RequestForm::query()->where('key', 'listing')->sole()), [
            'is_enabled' => '1', 'payment_mode' => 'none', 'fields' => [['key' => 'bad key!', 'label' => ['en' => 'X'], 'type' => 'text']],
        ])->assertSessionHasErrors('fields.0.key');
        auth()->logout();
        $fields = RequestForm::for('wanted')['fields'];
        $this->assertCount(2, $fields);

        $this->get(route('requests.wanted'))->assertSee('data-test="request-questions"', false)->assertSee('Fixture move-in month')->assertSee('June');
        $base = $this->contact(['purpose' => 'rent', 'type' => 'apartment', 'city' => 'riyadh']);
        $this->post(route('requests.wanted.store'), $base)->assertSessionHasErrors('answers.'.$fields[0]['key']);
        $this->post(route('requests.wanted.store'), [...$base, 'answers' => [$fields[0]['key'] => '1', $fields[1]['key'] => '1']])->assertSessionHasNoErrors();

        $answers = PropertyRequest::query()->sole()->detail('answers');
        $this->assertSame(['en' => 'June', 'ar' => 'يونيو'], $answers[0]['value']);
        $this->assertSame('Fixture pets?', $answers[1]['label']['en']);

        // Renaming the question later leaves the request as it was sent.
        $this->save('wanted', ['fields' => [['key' => $fields[0]['key'], 'label' => ['en' => 'Fixture renamed'], 'type' => 'text', 'required' => '0']]]);
        $request = PropertyRequest::query()->sole();
        $this->actingAsStaff($this->staff('property_manager'))->get(route('admin.requests.show', $request))->assertSee('data-test="request-answers"', false)->assertSee('Fixture move-in month')->assertDontSee('Fixture renamed');
    }
}
