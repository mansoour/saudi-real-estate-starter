<?php

namespace Tests\Feature;

use App\Jobs\SendAnnouncementJob;
use App\Models\Announcement;
use App\Models\ChatContact;
use App\Models\MemberProfile;
use App\Models\Partner;
use App\Models\User;
use App\Notifications\MemberNotification;
use App\Notifications\NotificationCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\ActsAsStaff;
use Tests\TestCase;

class NotificationsTest extends TestCase
{
    use ActsAsStaff, RefreshDatabase;

    private function notifyNow(User $user, string $type, array $params = [], ?string $url = null): void
    {
        $user->notifyNow(new MemberNotification($type, $params, $url));
    }

    public function test_members_see_notifications_in_their_language_and_opening_one_marks_it_read(): void
    {
        $member = User::factory()->create();
        $this->notifyNow($member, 'forum_reply', ['name' => 'Fixture', 'thread' => 'Fixture thread', 'excerpt' => 'Fixture reply.'], url('/community'));

        $this->actingAs($member)->get(route('notifications.index'))->assertOk()->assertSee('Fixture replied to “Fixture thread”', false);
        $this->actingAs($member)->withSession(['locale' => 'ar'])->get(route('notifications.index'))->assertSee('ردّ Fixture على «Fixture thread»', false);

        $id = $member->notifications()->first()->id;
        $this->actingAs($member)->post(route('notifications.open', $id))->assertRedirect(url('/community'));
        $this->assertSame(0, $member->unreadNotifications()->count());
    }

    public function test_the_api_lists_notifications_with_the_unread_count_and_marks_them_read(): void
    {
        $member = User::factory()->create();
        $this->notifyNow($member, 'team_message', ['subject' => 'Fixture subject', 'message' => 'Fixture message.']);

        $this->actingAs($member)->getJson('/api/v1/notifications')->assertOk()
            ->assertJsonPath('meta.unread_count', 1)
            ->assertJsonPath('data.0.title', 'Fixture subject')
            ->assertJsonPath('data.0.body', 'Fixture message.');

        $this->actingAs($member)->postJson('/api/v1/notifications/read-all')->assertNoContent();
        $this->assertSame(0, $member->unreadNotifications()->count());
    }

    public function test_a_notification_is_read_once_its_page_is_opened_directly(): void
    {
        $member = User::factory()->create();
        $this->notifyNow($member, 'forum_reply', ['name' => 'Fixture', 'thread' => 'Fixture thread', 'excerpt' => 'Fixture reply.'], route('billing.index').'?lang=ar#history');
        $this->notifyNow($member, 'forum_rating', ['name' => 'Fixture', 'thread' => 'Fixture thread'], route('profile.edit'));

        $this->actingAs($member)->get(route('billing.index'))->assertOk()->assertSee('data-test="unread-count"', false);
        $this->assertSame([route('profile.edit')], $member->unreadNotifications()->get()->pluck('data.url')->all(), 'its own page, whatever the language or section; not the others');

        // In the app, the bell says which page is open.
        $this->notifyNow($member, 'team_message', ['subject' => 'Fixture subject', 'message' => 'Fixture message.'], route('dashboard', ['path' => 'tasks']));
        $this->actingAs($member)->getJson('/api/v1/notifications?seen='.urlencode('/app/devices'))->assertJsonPath('meta.unread_count', 2);
        $this->actingAs($member)->getJson('/api/v1/notifications?seen='.urlencode('/app/tasks'))->assertJsonPath('meta.unread_count', 1);
    }

    public function test_staff_opening_a_conversation_from_the_admin_menu_read_its_notification(): void
    {
        $owner = $this->staff('owner');
        $other = User::factory()->create();
        $chat = route('admin.chats.show', ChatContact::factory()->create());
        $this->notifyNow($owner, 'forum_reply', ['name' => 'Fixture', 'thread' => 'Fixture thread', 'excerpt' => 'Fixture reply.'], $chat);
        $this->notifyNow($other, 'forum_reply', ['name' => 'Fixture', 'thread' => 'Fixture thread', 'excerpt' => 'Fixture reply.'], $chat);

        $this->actingAsStaff($owner)->get(route('admin.chats.contacts'))->assertOk();
        $this->assertSame(1, $owner->unreadNotifications()->count(), 'another page leaves it');
        $this->actingAsStaff($owner)->get($chat)->assertOk();
        $this->assertSame([0, 1], [$owner->unreadNotifications()->count(), $other->unreadNotifications()->count()], 'only the one who opened it');
    }

    public function test_settings_are_grouped_partner_alerts_show_once_applied_and_the_welcome_is_always_on(): void
    {
        $member = User::factory()->create(['notification_preferences' => ['welcome' => ['in_app' => false, 'email' => false]]]);
        $label = fn (string $type) => __("notifications.preferences.types.{$type}.label");

        $page = $this->actingAs($member)->get(route('notifications.settings'))->assertOk()
            ->assertSeeInOrder([__('notifications.preferences.groups.security'), __('notifications.preferences.groups.billing'), $label('payment_received')])
            ->assertDontSee($label('partner_status'))->assertDontSee($label('welcome'));
        $this->assertSame(['database', 'mail'], NotificationCatalog::channels($member, 'welcome'), 'on whatever was saved before');
        $this->assertSame(['database', 'mail'], NotificationCatalog::channels($member, 'review_approved'));

        Partner::query()->create(['user_id' => $member->id, 'status' => 'rejected', 'full_name' => 'Fixture Partner', 'phone' => '+15550000000', 'channels' => 'Fixture', 'plan' => 'Fixture', 'terms_accepted_at' => now()]);
        $this->actingAs($member)->get(route('notifications.settings'))->assertSee(__('notifications.preferences.groups.partners'))->assertSee($label('partner_payout'));
    }

    public function test_someone_else_cannot_open_my_notification(): void
    {
        $member = User::factory()->create();
        $this->notifyNow($member, 'forum_rating', ['name' => 'Fixture', 'thread' => 'Fixture']);

        $this->actingAs(User::factory()->create())->post(route('notifications.open', $member->notifications()->first()->id))->assertNotFound();
    }

    public function test_members_choose_channels_per_type_but_security_email_stays_on(): void
    {
        $member = User::factory()->create();

        $this->actingAs($member)->put(route('notifications.preferences'), ['preferences' => [
            'forum_reply' => ['in_app' => '1', 'email' => '0'],
            'security' => ['in_app' => '0', 'email' => '0'],
        ]])->assertRedirect();

        $member->refresh();
        $this->assertSame(['database'], (new MemberNotification('forum_reply'))->via($member));
        $this->assertSame(['mail'], (new MemberNotification('security'))->via($member));
    }

    public function test_a_password_change_sends_a_security_notice(): void
    {
        Notification::fake();
        $member = User::factory()->create();

        $this->actingAs($member)->put(route('password.update'), ['current_password' => 'password', 'password' => 'Fixture-Pass-123!', 'password_confirmation' => 'Fixture-Pass-123!'])
            ->assertSessionHasNoErrors();

        Notification::assertSentTo($member, MemberNotification::class, fn ($n) => $n->type === 'security' && $n->params['event'] === 'password_changed');
    }

    public function test_staff_send_an_announcement_to_an_audience(): void
    {
        $staff = $this->staff('owner');
        $member = User::factory()->create();
        User::factory()->unverified()->create();

        $this->actingAsStaff($staff)->post(route('admin.announcements.store'), [
            'title' => ['en' => 'Fixture news', 'ar' => 'خبر تجريبي'],
            'body' => ['en' => 'Fixture body.'],
            'audience' => 'all',
            'send_email' => '0',
        ])->assertRedirect(route('admin.announcements.index'));

        // The queue runs synchronously in tests: delivered in-app only, verified emails only.
        $this->assertSame(1, $member->notifications()->count());
        $this->actingAs($member)->getJson('/api/v1/notifications')->assertJsonPath('data.0.title', 'Fixture news');
        $this->assertSame(2, Announcement::query()->first()->recipients);
        $this->assertSame(1, SendAnnouncementJob::audience('staff')->count());

        // A retry or a second copy of the job never sends it again.
        (new SendAnnouncementJob(Announcement::query()->first()->id))->handle();
        $this->assertSame(1, $member->notifications()->count());
        $this->assertSame(2, Announcement::query()->first()->recipients);
    }

    public function test_announcements_need_the_permission(): void
    {
        $this->actingAsStaff($this->staff('support'))->get(route('admin.announcements.index'))->assertForbidden();
    }

    public function test_notification_settings_have_their_own_page_inside_the_account_menu(): void
    {
        $profile = MemberProfile::factory()->create(['username' => 'fixture_member', 'visibility' => 'public']);
        $member = $profile->user;

        foreach (['profile.edit', 'account.security', 'billing.index', 'usage.index', 'notifications.settings', 'member-profile.edit', 'account.privacy'] as $page) {
            $this->actingAs($member)->get(route($page))->assertOk()->assertSee('data-test="account-nav"', false);
        }
        // The notifications list is reached from the bell, not the account menu.
        $this->actingAs($member)->get(route('notifications.index'))->assertOk()->assertDontSee('data-test="account-nav"', false);
        $this->actingAs($member)->get(route('notifications.settings'))->assertSee('data-test="notification-preferences"', false);
        $this->actingAs($member)->get(route('profile.edit'))->assertDontSee('data-test="notification-preferences"', false);
        $this->actingAs($member)->get(route('community.members.show', 'fixture_member'))->assertOk()->assertDontSee('data-test="account-nav"', false);

        $this->actingAs($member)->put(route('notifications.preferences'), ['preferences' => []])->assertRedirect(route('notifications.settings'));
    }
}
