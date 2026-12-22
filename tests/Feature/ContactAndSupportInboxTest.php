<?php

namespace Tests\Feature;

use App\Models\SupportConversation;
use App\Models\User;
use App\Settings\SettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ActsAsStaff;
use Tests\TestCase;

class ContactAndSupportInboxTest extends TestCase
{
    use ActsAsStaff, RefreshDatabase;

    /** @var array<string, string> */
    private array $message = ['name' => 'Fixture Visitor', 'email' => 'visitor@example.test', 'topic' => 'billing', 'message' => 'A fixture question about billing.'];

    public function test_the_contact_page_shows_the_details_staff_filled_in_and_nothing_else(): void
    {
        // The office's email, phone and WhatsApp by default.
        $this->get(route('contact'))->assertOk()->assertSee('data-test="contact-details"', false)
            ->assertSee('mailto:'.config('saas.support_email'), false)->assertSee('tel:0509492070', false)->assertSee('https://wa.me/966509492070', false);
        app(SettingsService::class)->update(['contact.phone' => null, 'contact.whatsapp' => null], $this->staff());
        $this->get(route('contact'))->assertDontSee('tel:', false)->assertDontSee(__('public.contact.whatsapp_open'));

        app(SettingsService::class)->update(['contact.email' => 'hello@fixture.test', 'contact.whatsapp' => '+966500000000', 'contact.address' => ['en' => 'Fixture Street, Riyadh', 'ar' => 'شارع الاختبار، الرياض']], $this->staff());

        $this->get(route('contact'))->assertOk()->assertSee('data-test="contact-details"', false)
            ->assertSee('mailto:hello@fixture.test', false)->assertSee('Fixture Street, Riyadh')->assertSee(__('public.contact.whatsapp_open'));
    }

    public function test_a_visitor_can_send_a_message(): void
    {
        $this->withSession(['locale' => 'ar'])->post(route('contact.store'), $this->message)
            ->assertRedirect(route('contact'))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('support_conversations', ['email' => 'visitor@example.test', 'topic' => 'billing', 'locale' => 'ar', 'user_id' => null, 'channel' => 'form', 'status' => 'open']);
        $this->assertDatabaseHas('support_messages', ['direction' => 'in', 'body_text' => 'A fixture question about billing.']);
        $this->withSession(['locale' => 'ar'])->followingRedirects()->post(route('contact.store'), $this->message)
            ->assertSee(__('public.contact.sent', [], 'ar'));
    }

    public function test_a_signed_in_message_belongs_to_the_account_and_the_form_is_prefilled(): void
    {
        $user = User::factory()->create(['name' => 'Fixture Applicant']);

        $this->actingAs($user)->get(route('contact'))->assertSee('value="Fixture Applicant"', false);
        // The account's own address links the message to the account (a typed other address does not).
        $this->actingAs($user)->post(route('contact.store'), [...$this->message, 'email' => $user->email])->assertSessionHasNoErrors();

        $this->assertSame($user->id, SupportConversation::query()->sole()->user_id);
    }

    public function test_a_refund_request_from_a_receipt_names_the_payment(): void
    {
        $this->get(route('contact', ['topic' => 'refund', 'reference' => 'MB-000042']))->assertOk()
            ->assertSee(__('public.contact.refund_message', ['reference' => 'MB-000042']))
            ->assertSee(route('refunds'));
        $this->get(route('contact', ['reference' => '<script>']))->assertDontSee('&lt;script&gt;', false);

        $this->post(route('contact.store'), ['topic' => 'refund'] + $this->message)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('support_conversations', ['topic' => 'refund']);
    }

    public function test_invalid_messages_and_bots_are_rejected(): void
    {
        $this->post(route('contact.store'), [...$this->message, 'topic' => 'invented', 'message' => 'short'])
            ->assertSessionHasErrors(['topic', 'message']);
        $this->post(route('contact.store'), [...$this->message, 'website' => 'https://spam.example'])
            ->assertSessionHasErrors('website');

        $this->assertDatabaseCount('support_conversations', 0);
    }

    public function test_sending_is_rate_limited(): void
    {
        foreach (range(1, 5) as $attempt) {
            $this->post(route('contact.store'), $this->message)->assertRedirect();
        }

        $this->post(route('contact.store'), $this->message)->assertTooManyRequests();
    }

    public function test_support_staff_see_open_messages_and_resolving_is_audited(): void
    {
        $support = $this->staff('support');
        $open = SupportConversation::factory()->message('Open fixture message')->create(['subject' => 'Open fixture subject']);
        SupportConversation::factory()->resolved()->message('Resolved fixture message')->create(['subject' => 'Resolved fixture subject']);

        $this->actingAsStaff($support)->get(route('admin.support.index'))
            ->assertOk()
            ->assertSee('Open fixture subject')
            ->assertDontSee('Resolved fixture subject');

        $this->actingAsStaff($support)->post(route('admin.support.status', $open), ['status' => 'resolved'])->assertRedirect(route('admin.support.index', ['conversation' => $open->id]));

        $this->assertNotNull($open->fresh()->resolved_at);
        $this->assertSame($support->id, $open->fresh()->resolved_by);
        $this->assertDatabaseHas('audit_logs', ['action' => 'support.status', 'actor_id' => $support->id]);
        $this->actingAsStaff($support)->get(route('admin.support.index', ['box' => 'resolved']))->assertSee('Open fixture subject');
    }

    public function test_staff_without_support_access_cannot_read_the_inbox(): void
    {
        $translator = $this->staff('translator');

        $this->actingAsStaff($translator)->get(route('admin.support.index'))->assertForbidden();
        $this->actingAsStaff($translator)->get(route('admin.dashboard'))->assertDontSee(route('admin.support.index'));
    }

    public function test_messages_are_exported_with_the_account_and_deleted_with_it(): void
    {
        $user = User::factory()->create(['password' => 'Correct-Horse-9']);
        SupportConversation::factory()->for($user)->message('My own fixture message')->create();
        SupportConversation::factory()->create();

        $export = $this->actingAs($user)->get(route('account.export'))->assertOk()->streamedContent();
        $this->assertSame('My own fixture message', json_decode($export, true)['support_conversations'][0]['messages'][0]['message']);

        $this->actingAs($user)->delete(route('profile.destroy'), ['password' => 'Correct-Horse-9']);

        $this->assertDatabaseMissing('support_messages', ['body_text' => 'My own fixture message']);
        $this->assertDatabaseCount('support_conversations', 1);
    }
}
