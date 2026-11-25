<?php

namespace Tests\Feature;

use App\Models\Plan;
use App\Models\SignInDevice;
use App\Models\User;
use App\Notifications\MemberNotification;
use App\Notifications\NotificationCatalog;
use App\Notifications\NotificationPresenter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\ActsAsStaff;
use Tests\TestCase;

class NotificationTypesTest extends TestCase
{
    use ActsAsStaff, RefreshDatabase;

    private function signIn(User $user, ?string $deviceCookie = null): ?string
    {
        $request = $deviceCookie ? $this->withCookie(SignInDevice::COOKIE, $deviceCookie) : $this;
        $response = $request->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect();
        $this->post('/logout');
        $this->flushHeaders();
        $this->defaultCookies = [];

        return $response->getCookie(SignInDevice::COOKIE)?->getValue();
    }

    public function test_a_sign_in_from_a_new_browser_is_reported_but_not_the_first_or_a_known_one(): void
    {
        Notification::fake();
        $member = User::factory()->create();

        $first = $this->signIn($member);
        Notification::assertNothingSentTo($member);

        $this->signIn($member, $first);
        Notification::assertNothingSentTo($member);

        $this->signIn($member);
        Notification::assertSentTo($member, MemberNotification::class, fn ($n) => $n->type === 'new_login' && isset($n->params['device'], $n->params['ip']));
        $this->assertSame(2, SignInDevice::query()->where('user_id', $member->id)->count());
    }

    public function test_sign_up_welcomes_the_member_and_alerts_staff_who_follow_members(): void
    {
        Notification::fake();
        $owner = $this->staff();
        $translator = $this->staff('translator');

        $this->post('/register', ['name' => 'Fixture Newcomer', 'email' => 'newcomer@example.test', 'password' => 'Fixture-Pass-123!', 'password_confirmation' => 'Fixture-Pass-123!', 'terms' => 1]);
        $newcomer = User::query()->where('email', 'newcomer@example.test')->sole();

        Notification::assertSentTo($newcomer, MemberNotification::class, fn ($n) => $n->type === 'welcome');
        Notification::assertSentTo($owner, MemberNotification::class, fn ($n) => $n->type === 'staff_new_member' && $n->params['name'] === 'Fixture Newcomer');
        Notification::assertNotSentTo($translator, MemberNotification::class);
    }

    public function test_support_messages_alert_the_support_inbox_staff_only(): void
    {
        Notification::fake();
        $support = $this->staff('support');
        $member = User::factory()->create();

        $this->post(route('contact.store'), ['name' => 'Fixture Visitor', 'email' => 'visitor@example.test', 'topic' => 'account', 'message' => 'Fixture message text for support.']);

        Notification::assertSentTo($support, MemberNotification::class, fn ($n) => $n->type === 'staff_support_message');
        Notification::assertNotSentTo($member, MemberNotification::class);
        $this->assertSame([], NotificationCatalog::channels($member, 'staff_support_message'));
    }

    public function test_a_support_alert_names_a_form_topic_and_keeps_an_emails_own_subject(): void
    {
        $presenter = app(NotificationPresenter::class);

        $form = $presenter->text('staff_support_message', ['name' => 'Fixture Visitor', 'topic' => 'account']);
        $this->assertStringContainsString(__('public.contact.topics.account'), $form['title'].$form['body']);

        $email = $presenter->text('staff_support_message', ['name' => 'visitor@example.test', 'topic' => 'Your receipt. Fixture subject']);
        $this->assertStringContainsString('Your receipt. Fixture subject', $email['title'].$email['body']);
        $this->assertStringNotContainsString('public.contact.topics', $email['title'].$email['body']);
    }

    public function test_staff_alerts_appear_in_settings_only_for_staff_who_receive_them(): void
    {
        $member = User::factory()->create();
        $this->actingAs($member)->get(route('notifications.settings'))->assertSee('data-test="notification-group-billing"', false)->assertDontSee('data-test="notification-group-staff"', false);

        $support = $this->staff('support');
        $this->actingAsStaff($support)->get(route('notifications.settings'))->assertSee('data-test="notification-group-staff"', false)
            ->assertSee(__('notifications.preferences.types.staff_support_message.label'))
            ->assertDontSee(__('notifications.preferences.types.staff_health_failing.label'));
    }

    public function test_members_hear_when_staff_change_their_plan(): void
    {
        Notification::fake();
        $member = User::factory()->create();

        $this->actingAsStaff($this->staff())->post(route('admin.members.subscribe', $member), ['plan_id' => Plan::query()->where('code', 'pro')->sole()->id])->assertRedirect();

        Notification::assertSentTo($member, MemberNotification::class, fn ($n) => $n->type === 'plan_changed' && $n->params['plan'] === 'Pro');
    }
}
