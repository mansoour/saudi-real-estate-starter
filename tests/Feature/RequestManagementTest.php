<?php

namespace Tests\Feature;

use App\Mail\PropertyRequestUpdatedMail;
use App\Models\PropertyRequest;
use App\Models\RequestForm;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\ActsAsStaff;
use Tests\TestCase;

/**
 * Staff manage each request to the end (status, payment, refunds, history, an email to the
 * visitor), any role can be given the work, and staff add forms of their own. Fictional people
 * (test data).
 */
class RequestManagementTest extends TestCase
{
    use ActsAsStaff, RefreshDatabase;

    public function test_staff_start_complete_close_and_reopen_a_request_and_can_tell_the_visitor(): void
    {
        Mail::fake();
        $request = PropertyRequest::factory()->create(['email' => 'visitor@example.test']);
        $manager = $this->staff('property_manager');
        $this->actingAsStaff($manager)->get(route('admin.requests.show', $request))->assertOk()
            ->assertSee('data-test="request-action-start"', false)->assertSee('data-test="request-history"', false);

        $this->post(route('admin.requests.action', $request), ['action' => 'start'])->assertRedirect();
        $this->post(route('admin.requests.action', $request), ['action' => 'complete', 'message' => 'Fixture: the keys are ready.', 'notify' => '1']);
        $this->assertSame('completed', $request->fresh()->status);
        $this->assertNotNull($request->fresh()->handled_at);
        Mail::assertQueued(PropertyRequestUpdatedMail::class, fn ($mail) => $mail->hasTo('visitor@example.test') && $mail->action === 'complete' && $mail->staffMessage === 'Fixture: the keys are ready.');

        $this->post(route('admin.requests.action', $request), ['action' => 'reopen']);
        $this->post(route('admin.requests.action', $request), ['action' => 'close']);
        $this->assertSame('closed', $request->fresh()->status);
        Mail::assertQueuedCount(1);

        $this->assertSame(['close', 'reopen', 'complete', 'start'], $request->events()->where('type', 'status')->get()->pluck('data.action')->all());
        $this->get(route('admin.requests.show', $request))->assertSee('Fixture: the keys are ready.')->assertSee(__('requests.manage.events.complete'));
        $this->post(route('admin.requests.action', $request), ['action' => 'explode'])->assertSessionHasErrors('action');
    }

    public function test_payments_are_recorded_waived_and_refunded_in_full_or_in_part(): void
    {
        Mail::fake();
        $request = PropertyRequest::factory()->create(['payment_status' => 'pending', 'payment_mode' => 'full', 'payment_amount' => 1000]);
        $free = PropertyRequest::factory()->create();
        $this->actingAsStaff($this->staff('property_manager'));

        $this->post(route('admin.requests.action', $free), ['action' => 'refund', 'amount' => 10])->assertNotFound();
        $this->post(route('admin.requests.action', $request), ['action' => 'mark_paid'])->assertSessionHasErrors('amount');
        $this->post(route('admin.requests.action', $request), ['action' => 'mark_paid', 'amount' => '1000', 'reference' => 'TRX-99']);
        $request->refresh();
        $this->assertSame(['paid', '1000.00', 'TRX-99'], [$request->payment_status, $request->paid_amount, $request->payment_reference]);

        $this->post(route('admin.requests.action', $request), ['action' => 'refund', 'amount' => '1500'])->assertSessionHasErrors('amount');
        $this->post(route('admin.requests.action', $request), ['action' => 'refund', 'amount' => '400', 'message' => 'Fixture partial']);
        $this->assertSame(['partly_refunded', '400.00'], [$request->fresh()->payment_status, $request->fresh()->refunded_amount]);
        $this->post(route('admin.requests.action', $request), ['action' => 'refund', 'amount' => '600']);
        $this->assertSame(['refunded', '1000.00'], [$request->fresh()->payment_status, $request->fresh()->refunded_amount]);

        $this->get(route('admin.requests.index', ['payment' => 'refunded']))->assertSee($request->reference())->assertDontSee($free->reference());
        $this->assertSame(3, $request->events()->where('type', 'payment')->count());
    }

    public function test_any_role_can_be_given_the_requests_and_staff_see_what_is_assigned_to_them(): void
    {
        $role = Role::findOrCreate('fixture_agent', 'web');
        $agent = $this->staff('fixture_agent');
        $this->actingAsStaff($agent)->get(route('admin.requests.index'))->assertForbidden();

        $role->givePermissionTo(['admin.access', 'requests.manage']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $mine = PropertyRequest::factory()->create(['name' => 'Fixture Mine', 'assigned_to' => $agent->id]);
        PropertyRequest::factory()->create(['name' => 'Fixture Theirs']);

        $this->actingAsStaff($agent->fresh())->get(route('admin.requests.index', ['mine' => 1]))->assertOk()->assertSee('Fixture Mine')->assertDontSee('Fixture Theirs');
        $this->post(route('admin.requests.action', $mine), ['action' => 'complete'])->assertRedirect();
    }

    public function test_staff_add_a_form_of_their_own_and_its_requests_arrive_under_its_name(): void
    {
        Mail::fake();
        $manager = $this->staff('property_manager');
        $this->actingAsStaff($manager)->post(route('admin.request-forms.store'), ['name' => ['en' => 'Fixture inspection', 'ar' => 'فحص تجريبي']]);
        $form = RequestForm::query()->where('is_custom', true)->sole();
        $this->assertSame('fixture-inspection', $form->key);
        $this->assertFalse($form->is_enabled);

        auth()->logout();
        $this->get(route('forms.show', $form->key))->assertNotFound();

        $this->actingAsStaff($manager)->put(route('admin.request-forms.update', $form), [
            'is_enabled' => '1', 'payment_mode' => 'none', 'name' => ['en' => 'Fixture inspection', 'ar' => 'فحص تجريبي'], 'intro' => ['en' => 'Fixture intro text.'],
            'fields' => [['key' => '', 'label' => ['en' => 'Fixture building age'], 'type' => 'number', 'required' => '1']],
        ])->assertSessionHasNoErrors();
        auth()->logout();

        $question = RequestForm::for($form->key)['fields'][0]['key'];
        $this->get('/')->assertSee('data-test="footer-form-fixture-inspection"', false);
        $this->get(route('forms.show', $form->key))->assertOk()->assertSee('Fixture intro text.')->assertSee('Fixture building age');
        $this->post(route('forms.store', $form->key), ['name' => 'Fixture Visitor', 'phone' => '0551234567'])->assertSessionHasErrors('answers.'.$question);
        $this->post(route('forms.store', $form->key), ['name' => 'Fixture Visitor', 'phone' => '0551234567', 'answers' => [$question => '12']])->assertRedirect(route('forms.show', $form->key));

        $request = PropertyRequest::query()->sole();
        $this->assertSame(['fixture-inspection', 'Fixture inspection'], [$request->kind, $request->kindLabel()]);
        $this->actingAsStaff($manager)->get(route('admin.requests.index', ['kind' => $form->key]))->assertOk()->assertSee('Fixture Visitor')->assertSee('Fixture inspection');

        // A form with requests is switched off rather than deleted.
        $this->delete(route('admin.request-forms.destroy', $form))->assertSessionHas('status', 'in-use');
        $request->delete();
        $this->delete(route('admin.request-forms.destroy', $form))->assertRedirect(route('admin.request-forms.index'));
        $this->assertModelMissing($form);
    }
}
