<?php

namespace Tests\Feature\Admin;

use App\Jobs\ReceiveSupportEmail;
use App\Mail\SupportReplyMail;
use App\Models\SupportConversation;
use App\Models\SupportMessage;
use App\Models\User;
use App\Services\Inbox\Inbox;
use App\Services\Inbox\ResendReceiving;
use App\Settings\SettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\ActsAsStaff;
use Tests\TestCase;

class SupportInboxTest extends TestCase
{
    use ActsAsStaff, RefreshDatabase;

    private const SECRET = 'whsec_'.'Zml4dHVyZS13ZWJob29rLXNlY3JldA==';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('uploads');
        config(['services.resend.key' => 're_fixture', 'services.resend.webhook_secret' => self::SECRET]);
        app(SettingsService::class)->update(['support.email' => 'support@example.test'], User::factory()->create());
    }

    /**
     * A received email as Resend's API returns it, with its attachments.
     *
     * @param  array<string, mixed>  $email
     * @param  list<array<string, mixed>>  $attachments
     */
    private function resendReturns(string $id, array $email, array $attachments = []): void
    {
        Http::fake([
            "api.resend.com/emails/receiving/{$id}/attachments" => Http::response(['object' => 'list', 'data' => $attachments]),
            "api.resend.com/emails/receiving/{$id}" => Http::response($email + ['id' => $id, 'to' => ['support@example.test'], 'headers' => [], 'html' => null]), // Resend gives no sender check result for received mail
            'files.fixture.test/*' => Http::response('%PDF-1.4 fixture'),
        ]);
    }

    private function receive(string $id): void
    {
        (new ReceiveSupportEmail($id))->handle(app(ResendReceiving::class), app(Inbox::class));
    }

    /** @param  array<string, mixed>  $payload */
    private function webhook(array $payload): TestResponse
    {
        $timestamp = time();
        $signature = base64_encode(hash_hmac('sha256', "msg_fixture.{$timestamp}.".json_encode($payload), base64_decode(substr(self::SECRET, 6)), true));
        $headers = ['svix-id' => 'msg_fixture', 'svix-timestamp' => (string) $timestamp, 'svix-signature' => "v1,{$signature}", 'Content-Type' => 'application/json'];

        return $this->call('POST', route('webhooks.resend'), [], [], [], $this->transformHeadersToServerVars($headers), json_encode($payload));
    }

    public function test_a_received_email_is_queued_from_the_signed_webhook_only_while_receiving_is_on(): void
    {
        Queue::fake();
        $this->webhook(['type' => 'email.received', 'data' => ['email_id' => 'em_fixture_1']])->assertNoContent();
        Queue::assertPushed(ReceiveSupportEmail::class, fn ($job) => $job->emailId === 'em_fixture_1');

        app(SettingsService::class)->update(['support.receiving' => false], User::factory()->create());
        $this->webhook(['type' => 'email.received', 'data' => ['email_id' => 'em_fixture_2']])->assertNoContent();
        Queue::assertNotPushed(ReceiveSupportEmail::class, fn ($job) => $job->emailId === 'em_fixture_2');
    }

    public function test_mail_received_for_another_site_on_the_same_resend_account_is_not_filed(): void
    {
        $this->resendReturns('em_other', ['from' => 'alerts@other-site.test', 'to' => ['info@other-site.test'], 'subject' => 'Fixture: other site', 'text' => 'Not ours.']);
        $this->receive('em_other');
        $this->assertSame(0, SupportConversation::query()->count());

        $this->resendReturns('em_ours', ['from' => 'member@example.net', 'to' => ['info@other-site.test'], 'cc' => ['Support <Support@Example.test>'], 'subject' => 'Fixture: ours', 'text' => 'Ours.']);
        $this->receive('em_ours');
        $this->resendReturns('em_bcc', ['from' => 'other@example.net', 'to' => ['info@other-site.test'], 'bcc' => ['support@example.test'], 'subject' => 'Fixture: blind copy', 'text' => 'Ours too.']);
        $this->receive('em_bcc');

        $this->assertSame(['Fixture: blind copy', 'Fixture: ours'], SupportConversation::query()->orderBy('subject')->pluck('subject')->all());
    }

    public function test_a_new_email_starts_a_conversation_with_its_files_and_finds_the_member(): void
    {
        $member = User::factory()->create(['email' => 'layla@example.test']);
        $this->resendReturns('em_new', ['from' => 'Layla Fixture <Layla@Example.test>', 'subject' => 'Question about my plan', 'text' => 'Hello, fixture question.', 'message_id' => '<abc@mail.example.test>'], [
            ['id' => 'att_1', 'filename' => 'offer.pdf', 'size' => 16, 'content_type' => 'application/pdf', 'download_url' => 'https://files.fixture.test/offer.pdf'],
        ]);

        $this->receive('em_new');

        $conversation = SupportConversation::query()->sole();
        $this->assertSame(['layla@example.test', 'Layla Fixture', $member->id, 'email', 'open', true], [$conversation->email, $conversation->name, $conversation->user_id, $conversation->channel, $conversation->status, $conversation->is_unread]);
        $message = $conversation->messages()->sole();
        $this->assertSame(['in', 'Hello, fixture question.', 'abc@mail.example.test', 'em_new'], [$message->direction, $message->body_text, $message->message_id, $message->resend_id]);
        $file = $message->attachments()->sole();
        $this->assertSame('offer.pdf', $file->filename);
        Storage::disk('uploads')->assertExists($file->path);

        // The same email delivered twice is kept once.
        $this->receive('em_new');
        $this->assertSame(1, SupportMessage::query()->count());
    }

    public function test_staff_are_warned_that_a_member_found_by_email_address_is_not_verified(): void
    {
        $support = $this->staff('support');
        User::factory()->create(['email' => 'layla@example.test']);
        $this->resendReturns('em_member', ['from' => 'layla@example.test', 'subject' => 'Change my email', 'text' => 'Please change my account email.']);
        $this->receive('em_member');
        $conversation = SupportConversation::query()->sole();

        $this->actingAsStaff($support)->get(route('admin.support.index', ['conversation' => $conversation->id]))
            ->assertOk()->assertSee('data-test="email-sender-unverified"', false);
    }

    public function test_answers_find_their_conversation_by_reply_token_message_id_reference_or_recent_address(): void
    {
        $resolved = SupportConversation::factory()->resolved()->create(['email' => 'one@example.test', 'last_message_at' => now()->subDays(90)]);
        $this->resendReturns('em_token', ['from' => 'someone-else@example.test', 'to' => ['support+'.$resolved->token.'@example.test'], 'subject' => 'Re: anything', 'text' => 'By token.']);
        $this->receive('em_token');
        $this->assertSame('open', $resolved->fresh()->status);
        $this->assertSame(1, $resolved->messages()->count());

        $threaded = SupportConversation::factory()->create(['email' => 'two@example.test']);
        $threaded->messages()->create(['direction' => 'out', 'body_text' => 'Our reply', 'message_id' => 'support.1.abc@example.test']);
        $this->resendReturns('em_header', ['from' => 'two@example.test', 'subject' => 'Re: x', 'text' => 'By header.', 'headers' => ['In-Reply-To' => '<support.1.abc@example.test>']]);
        $this->receive('em_header');
        $this->assertSame(2, $threaded->messages()->count());

        $recent = SupportConversation::factory()->create(['email' => 'three@example.test', 'status' => 'waiting']);
        $this->resendReturns('em_recent', ['from' => 'three@example.test', 'subject' => 'Another thing', 'text' => 'By address.']);
        $this->receive('em_recent');
        $this->assertSame(1, $recent->messages()->count());
        $this->assertSame(3, SupportConversation::query()->count());
    }

    public function test_auto_replies_and_our_own_mail_are_ignored_and_failed_checks_go_to_spam(): void
    {
        $this->resendReturns('em_auto', ['from' => 'away@example.test', 'subject' => 'Out of office', 'text' => 'Away.', 'headers' => ['Auto-Submitted' => 'auto-replied']]);
        $this->receive('em_auto');
        $this->resendReturns('em_loop', ['from' => 'support@example.test', 'subject' => 'Loop', 'text' => 'Ours.']);
        $this->receive('em_loop');
        $this->assertSame(0, SupportConversation::query()->count());

        $this->resendReturns('em_spoof', ['from' => 'ceo@bank.test', 'subject' => 'Urgent', 'text' => 'Pay now.', 'authentication' => ['spf' => 'fail', 'dkim' => 'fail', 'dmarc' => 'fail']]);
        $this->receive('em_spoof');
        $this->assertTrue(SupportConversation::query()->sole()->is_spam);
    }

    public function test_a_reply_is_emailed_in_the_same_thread_and_notes_stay_with_staff(): void
    {
        Mail::fake();
        $support = $this->staff('support');
        $conversation = SupportConversation::factory()->create(['email' => 'visitor@example.test', 'subject' => 'Need help']);
        $conversation->messages()->create(['direction' => 'in', 'from_email' => 'visitor@example.test', 'body_text' => 'Help please', 'message_id' => 'their-1@example.test']);

        $this->actingAsStaff($support)->post(route('admin.support.reply', $conversation), ['body' => '**Hello** <script>x</script>', 'files' => [UploadedFile::fake()->create('guide.pdf', 20, 'application/pdf')]])
            ->assertRedirect(route('admin.support.index', ['conversation' => $conversation->id]));

        $reply = SupportMessage::query()->where('direction', 'out')->sole();
        Mail::assertSent(SupportReplyMail::class, function (SupportReplyMail $mail) use ($conversation, $reply) {
            $headers = $mail->headers();

            return $mail->hasTo('visitor@example.test')
                && $mail->hasReplyTo('support+'.$conversation->token.'@example.test')
                && $mail->envelope()->subject === 'Re: Need help [#'.$conversation->id.']'
                && $headers->messageId === $reply->message_id
                && $headers->text === ['In-Reply-To' => '<their-1@example.test>']
                && count($mail->attachments()) === 1;
        });
        $this->assertStringContainsString('<strong>Hello</strong>', $reply->body_html);
        $this->assertStringNotContainsString('<script>', $reply->body_html);
        $this->assertSame(['waiting', $support->id], [$conversation->fresh()->status, $conversation->fresh()->assigned_to]);

        $this->actingAsStaff($support)->post(route('admin.support.note', $conversation), ['body' => 'Fixture internal note'])->assertRedirect();
        Mail::assertSentCount(1);
        $this->actingAsStaff($support)->get(route('admin.support.index', ['conversation' => $conversation->id]))->assertOk()
            ->assertSee('Fixture internal note')->assertSee('data-test="message-note"', false);
    }

    public function test_staff_start_an_email_conversation_merge_threads_and_link_addresses(): void
    {
        Mail::fake();
        $support = $this->staff('support');
        $member = User::factory()->create(['email' => 'member@example.test']);

        $this->actingAsStaff($support)->post(route('admin.support.compose'), ['email' => 'other@example.test', 'subject' => 'Your documents', 'body' => 'Please send them.'])->assertRedirect();
        $started = SupportConversation::query()->sole();
        $this->assertSame(['email', 'waiting'], [$started->channel, $started->status]);

        $this->actingAsStaff($support)->post(route('admin.support.link', $started), ['member_email' => 'member@example.test'])->assertRedirect();
        $this->assertSame($member->id, $started->fresh()->user_id);

        $second = SupportConversation::factory()->message('Second thread')->create(['email' => 'other@example.test']);
        $this->actingAsStaff($support)->post(route('admin.support.merge', $second), ['into' => $started->id])->assertRedirect();
        $this->assertModelMissing($second);
        $this->assertSame(2, $started->messages()->count());
        $this->assertDatabaseHas('audit_logs', ['action' => 'support.merged']);
    }

    public function test_received_html_opens_only_in_a_sandbox_and_staff_without_support_access_are_refused(): void
    {
        $conversation = SupportConversation::factory()->create();
        $message = $conversation->messages()->create(['direction' => 'in', 'body_text' => 'x', 'body_html' => '<p>Hi</p><script>alert(1)</script><img src="https://tracker.test/p.gif">']);
        $support = $this->staff('support');

        $response = $this->actingAsStaff($support)->get(route('admin.support.messages.html', $message))->assertOk();
        $this->assertStringStartsWith('sandbox', $response->headers->get('Content-Security-Policy'));
        $this->assertStringContainsString('img-src data: cid:', $response->headers->get('Content-Security-Policy'));
        $this->assertStringContainsString('img-src https:', $this->actingAsStaff($support)->get(route('admin.support.messages.html', [$message, 'images' => 1]))->headers->get('Content-Security-Policy'));

        $translator = $this->staff('translator');
        $this->actingAsStaff($translator)->get(route('admin.support.messages.html', $message))->assertForbidden();
        $this->actingAsStaff($translator)->post(route('admin.support.reply', $conversation), ['body' => 'x'])->assertForbidden();
    }
}
