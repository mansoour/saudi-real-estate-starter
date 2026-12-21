<?php

namespace Tests\Feature;

use App\Models\SignInDevice;
use App\Models\User;
use App\Notifications\Channels\TelegramChannel;
use App\Notifications\Channels\WhatsAppChannel;
use App\Notifications\EmailTemplates;
use App\Notifications\MemberNotification;
use App\Notifications\NotificationCatalog;
use App\Notifications\QueuedVerifyEmail;
use App\Settings\SettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\TestCase;

class FollowUpsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
    }

    private function followUps(): void
    {
        $this->artisan('saas:follow-ups')->assertSuccessful();
    }

    private function sentFollowUps(User $user, string $kind): int
    {
        return Notification::sent($user, MemberNotification::class)->filter(fn (MemberNotification $n) => $n->type === 'follow_up_'.$kind)->count();
    }

    public function test_an_unconfirmed_email_gets_the_link_again_as_often_as_set(): void
    {
        $user = User::factory()->unverified()->create(['created_at' => now()->subHours(25)]);

        $this->followUps();
        $this->followUps();
        Notification::assertSentToTimes($user, QueuedVerifyEmail::class, 1);

        $this->travel(49)->hours();
        $this->followUps();
        $this->travel(49)->hours();
        $this->followUps();
        Notification::assertSentToTimes($user, QueuedVerifyEmail::class, 2);
    }

    public function test_an_unfinished_start_gets_one_follow_up(): void
    {
        $user = User::factory()->create(['created_at' => now()->subDays(3)]);

        $this->followUps();
        $this->followUps();

        $this->assertSame(1, $this->sentFollowUps($user, 'onboarding'));
    }

    public function test_members_away_for_long_hear_once_and_switched_off_follow_ups_send_nothing(): void
    {
        $away = User::factory()->create(['created_at' => now()->subDays(90)]);
        SignInDevice::query()->create(['user_id' => $away->id, 'token_hash' => Str::random(40), 'last_seen_at' => now()->subDays(31)]);

        $this->followUps();
        $this->assertSame(0, $this->sentFollowUps($away, 'inactive'), 'off until switched on');

        app(SettingsService::class)->update(['follow_ups.inactive' => true, 'follow_ups.onboarding' => false], User::factory()->create());
        $this->followUps();
        $this->followUps();
        $this->assertSame(1, $this->sentFollowUps($away, 'inactive'));
        $this->assertSame(0, $this->sentFollowUps($away, 'onboarding'));
    }

    public function test_members_on_telegram_or_whatsapp_get_only_essentials_by_email_while_the_setting_is_on(): void
    {
        $onTelegram = ['database', 'mail', TelegramChannel::class];
        $this->assertTrue(NotificationCatalog::chatReplacesEmail('follow_up_onboarding', $onTelegram));
        $this->assertTrue(NotificationCatalog::chatReplacesEmail('announcement', ['database', 'mail', WhatsAppChannel::class]));
        $this->assertFalse(NotificationCatalog::chatReplacesEmail('order_paid', $onTelegram), 'orders are still emailed');
        $this->assertFalse(NotificationCatalog::chatReplacesEmail('security', $onTelegram));
        $this->assertFalse(NotificationCatalog::chatReplacesEmail('announcement', ['database', 'mail']), 'no chat channel: email stays');

        app(SettingsService::class)->update(['notifications.chat_first' => false], User::factory()->create());
        $this->assertFalse(NotificationCatalog::chatReplacesEmail('announcement', $onTelegram));
    }

    public function test_emails_greet_members_by_their_own_first_name_not_their_profile_name(): void
    {
        $member = User::factory()->create(['name' => 'Layla Fixture']);
        $member->memberProfile()->create(['username' => 'fixture_handle', 'display_name' => 'Fixture Handle']);

        $mail = (new MemberNotification('follow_up_onboarding', [], route('dashboard')))->toMail($member->fresh());

        $this->assertStringContainsString('Layla', (string) $mail->greeting);
        $this->assertStringNotContainsString('Fixture Handle', (string) $mail->greeting);
    }

    public function test_every_email_template_has_a_name_and_hint_in_both_languages(): void
    {
        $templates = app(EmailTemplates::class);
        foreach (['ar', 'en'] as $locale) {
            app()->setLocale($locale);
            foreach (array_keys(EmailTemplates::TEMPLATES) as $key) {
                $this->assertStringNotContainsString('email_templates.names', $templates->label($key), "{$key} in {$locale}");
                $this->assertStringNotContainsString('preferences.types', $templates->label($key, 'hint'), "{$key} hint in {$locale}");
            }
        }
    }
}
