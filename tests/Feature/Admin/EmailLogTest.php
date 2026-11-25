<?php

namespace Tests\Feature\Admin;

use App\Models\EmailLog;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\ActsAsStaff;
use Tests\TestCase;

class EmailLogTest extends TestCase
{
    use ActsAsStaff, RefreshDatabase;

    private const SECRET = 'whsec_'.'Zml4dHVyZS13ZWJob29rLXNlY3JldA==';

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, string>
     */
    private function signed(array $payload, ?int $timestamp = null, string $secret = self::SECRET): array
    {
        $timestamp ??= time();
        $signature = base64_encode(hash_hmac('sha256', "msg_fixture.{$timestamp}.".json_encode($payload), base64_decode(substr($secret, 6)), true));

        return ['svix-id' => 'msg_fixture', 'svix-timestamp' => (string) $timestamp, 'svix-signature' => "v1,{$signature}"];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function postWebhook(array $payload, array $headers): TestResponse
    {
        return $this->call('POST', route('webhooks.resend'), [], [], [], $this->transformHeadersToServerVars($headers + ['Content-Type' => 'application/json']), json_encode($payload));
    }

    public function test_every_sent_email_is_logged_with_its_recipient_and_type(): void
    {
        $user = User::factory()->create(['email' => 'fixture@example.test']);
        $user->notify(new ResetPassword('fixture-token'));

        $log = EmailLog::query()->sole();
        $this->assertSame('fixture@example.test', $log->to);
        $this->assertSame($user->id, $log->user_id);
        $this->assertSame('ResetPassword', $log->kind);
        $this->assertSame(EmailLog::SENT, $log->status);
        $this->assertNotNull($log->provider_id);
    }

    public function test_signed_delivery_events_update_the_log_and_a_bounce_is_not_hidden(): void
    {
        config(['services.resend.webhook_secret' => self::SECRET]);
        $log = EmailLog::factory()->create(['provider_id' => 'fixture-resend-id']);

        $bounce = ['type' => 'email.bounced', 'created_at' => now()->toIso8601String(), 'data' => ['email_id' => 'fixture-resend-id', 'bounce' => ['message' => 'Fixture mailbox does not exist']]];
        $this->postWebhook($bounce, $this->signed($bounce))->assertNoContent();

        $opened = ['type' => 'email.opened', 'created_at' => now()->toIso8601String(), 'data' => ['email_id' => 'fixture-resend-id']];
        $this->postWebhook($opened, $this->signed($opened))->assertNoContent();

        $log->refresh();
        $this->assertSame('bounced', $log->status);
        $this->assertSame('Fixture mailbox does not exist', $log->error);
        $this->assertCount(2, $log->events);
    }

    public function test_unsigned_wrongly_signed_or_stale_webhooks_are_refused(): void
    {
        config(['services.resend.webhook_secret' => self::SECRET]);
        EmailLog::factory()->create(['provider_id' => 'fixture-resend-id']);
        $payload = ['type' => 'email.delivered', 'data' => ['email_id' => 'fixture-resend-id']];

        $this->postWebhook($payload, [])->assertUnauthorized();
        $this->postWebhook($payload, $this->signed($payload, secret: 'whsec_'.base64_encode('another-secret')))->assertUnauthorized();
        $this->postWebhook($payload, $this->signed($payload, time() - 3600))->assertUnauthorized();
        $this->assertSame(EmailLog::SENT, EmailLog::query()->sole()->status);

        config(['services.resend.webhook_secret' => null]);
        $this->postWebhook($payload, $this->signed($payload))->assertNotFound();
    }

    public function test_staff_filter_emails_by_problems_and_open_the_history(): void
    {
        EmailLog::factory()->create(['to' => 'ok@example.test']);
        $bounced = EmailLog::factory()->status('bounced')->create(['to' => 'bounced@example.test', 'events' => [['status' => 'bounced', 'at' => now()->toIso8601String(), 'reason' => 'Fixture reason']]]);
        $owner = $this->staff('owner');

        $this->actingAsStaff($owner)->get(route('admin.emails.index', ['status' => 'problems']))
            ->assertOk()->assertSee('bounced@example.test')->assertDontSee('ok@example.test');
        $this->actingAsStaff($owner)->get(route('admin.emails.show', $bounced))->assertOk()->assertSee('Fixture reason');
        $this->actingAsStaff($this->staff('support'))->get(route('admin.emails.index'))->assertForbidden();
    }
}
