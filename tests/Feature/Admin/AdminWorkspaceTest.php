<?php

namespace Tests\Feature\Admin;

use App\Branding\Branding;
use App\Models\SupportConversation;
use App\Models\User;
use App\Notifications\EmailTemplateTest;
use App\Notifications\MemberNotification;
use App\Notifications\QueuedVerifyEmail;
use App\Settings\SettingsService;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Js;
use Tests\Concerns\ActsAsStaff;
use Tests\TestCase;

class AdminWorkspaceTest extends TestCase
{
    use ActsAsStaff, RefreshDatabase;

    /**
     * @param  array<string, mixed>  $values
     */
    private function settings(array $values): void
    {
        app(SettingsService::class)->update($values, User::factory()->create());
    }

    public function test_the_overview_shows_figures_attention_and_latest_activity(): void
    {
        $member = User::factory()->create(['name' => 'Fixture Newest Member']);
        SupportConversation::factory()->create();

        $this->actingAsStaff($this->staff('owner'))->get(route('admin.dashboard'))->assertOk()
            ->assertSee('data-test="dashboard-figures"', false)
            ->assertSee('data-test="requests-chart"', false)
            ->assertSee('data-test="dashboard-attention"', false)
            ->assertSee('Fixture Newest Member');

        // Panels follow permissions: a translator sees none of the member figures.
        $this->actingAsStaff($this->staff('translator'))->get(route('admin.dashboard'))->assertOk()
            ->assertDontSee('data-test="dashboard-figures"', false)->assertDontSee($member->email);
    }

    public function test_visits_are_counted_once_a_day_per_visitor_and_shown_on_the_overview(): void
    {
        $this->get(route('home'))->assertOk();
        $this->get(route('about'))->assertOk();
        $this->withHeader('User-Agent', 'Googlebot/2.1')->get(route('home'));

        $today = now(config('saas.business_timezone'))->toDateString();
        $this->assertDatabaseHas('site_visits', ['day' => $today, 'visits' => 1, 'page_views' => 2]);

        $this->actingAsStaff($this->staff('owner'))->get(route('admin.dashboard'))
            ->assertSee(__('admin.dashboard.figures.visits'))
            ->assertSee(__('admin.dashboard.figures.visits_today'));
    }

    public function test_the_sidebar_groups_sections_and_marks_the_current_page(): void
    {
        $this->actingAsStaff($this->staff('owner'))->get(route('admin.members.index'))->assertOk()
            ->assertSee(__('admin.nav.groups.members'))->assertSee(__('admin.nav.groups.system'))
            ->assertSee('aria-current="page"', false);
    }

    public function test_settings_are_tabs_and_open_on_the_tab_with_an_error(): void
    {
        $owner = $this->staff('owner');

        $this->actingAsStaff($owner)->get(route('admin.settings.edit'))->assertOk()->assertSee('role="tablist"', false)->assertSee('data-test="tab-security"', false);
        $this->actingAsStaff($owner)->from(route('admin.settings.edit'))->followingRedirects()
            ->put(route('admin.settings.update'), ['settings' => ['security_lockout_attempts' => 'many']])
            ->assertSee('tab: '.Js::from('security'), false);
    }

    public function test_email_confirmation_can_be_switched_off(): void
    {
        Notification::fake();
        $this->post('/register', ['phone' => '0500000000', 'name' => 'Fixture', 'email' => 'on@example.test', 'password' => 'Fixture-Pass-123!', 'password_confirmation' => 'Fixture-Pass-123!', 'terms' => 1]);
        Notification::assertSentTo(User::query()->where('email', 'on@example.test')->sole(), QueuedVerifyEmail::class);
        auth()->logout();

        $this->settings(['security.email_verification' => false]);
        $this->post('/register', ['phone' => '0500000000', 'name' => 'Fixture', 'email' => 'off@example.test', 'password' => 'Fixture-Pass-123!', 'password_confirmation' => 'Fixture-Pass-123!', 'terms' => 1]);
        $user = User::query()->where('email', 'off@example.test')->sole();
        $this->assertTrue($user->hasVerifiedEmail());
        Notification::assertNotSentTo($user, QueuedVerifyEmail::class);
    }

    public function test_the_main_language_applies_to_visitors_who_have_not_chosen(): void
    {
        $this->settings(['appearance.default_locale' => 'ar']);

        $this->get('/')->assertSee('dir="rtl"', false);
        $this->withSession(['locale' => 'en'])->get('/')->assertSee('dir="ltr"', false);
    }

    public function test_email_templates_change_wording_per_language_and_can_switch_emails_off(): void
    {
        $owner = $this->staff('owner');

        $this->actingAsStaff($owner)->put(route('admin.email-templates.update', 'verify_email'), ['content' => [
            'en' => ['subject' => 'Fixture: confirm, {member}', 'intro' => 'Fixture intro for {member}.'],
        ]])->assertRedirect();

        $member = User::factory()->create(['name' => 'Layla Fixture']);
        $mail = (new VerifyEmail)->toMail($member);
        $this->assertSame('Fixture: confirm, Layla', $mail->subject);
        $this->assertContains('Fixture intro for Layla.', $mail->introLines);

        // Arabic still uses the built-in wording.
        app()->setLocale('ar');
        $this->assertNotSame('Fixture: confirm, Layla', (new VerifyEmail)->toMail($member)->subject);
        app()->setLocale('en');

        $this->actingAsStaff($owner)->get(route('admin.email-templates.preview', ['template' => 'verify_email', 'locale' => 'en']))->assertOk()->assertSee('Fixture intro for Sara.', false);

        $this->actingAsStaff($owner)->put(route('admin.email-templates.update', 'member.review_approved'), ['is_enabled' => 0]);
        $this->assertSame(['database'], (new MemberNotification('review_approved'))->via($member));

        // Security notices cannot be switched off.
        $this->actingAsStaff($owner)->put(route('admin.email-templates.update', 'member.security'), ['is_enabled' => 0]);
        $this->assertContains('mail', (new MemberNotification('security', forceEmail: true))->via($member));

        $this->actingAsStaff($owner)->post(route('admin.email-templates.reset', 'verify_email'))->assertRedirect();
        $this->assertNotSame('Fixture: confirm, Layla', (new VerifyEmail)->toMail($member)->subject);
    }

    public function test_an_arabic_email_reads_right_to_left_in_arabic_with_every_letter_intact(): void
    {
        $owner = $this->staff('owner');
        // "م" is the bytes D9 85; 0x85 was once taken for a line break, breaking the letter.
        $this->actingAsStaff($owner)->put(route('admin.email-templates.update', 'member.announcement'), ['content' => [
            'ar' => ['outro' => "سطر أول مع ميم\nمن إعدادات حسابك"],
        ]])->assertRedirect();

        $html = $this->actingAsStaff($owner)->get(route('admin.email-templates.preview', ['template' => 'member.announcement', 'locale' => 'ar']))->assertOk()->getContent();

        $this->assertStringNotContainsString("\u{FFFD}", $html);
        $this->assertStringContainsString('سطر أول مع ميم', $html);
        $this->assertStringContainsString('dir="rtl"', $html);
        // Arabic sample values, the Arabic brand in the sign-off, no English sample text.
        $this->assertStringContainsString('سارة', $html);
        $this->assertStringContainsString(e(app(Branding::class)->name('ar')), $html);
        $this->assertStringNotContainsString('The approved list was updated this week.', $html);
        // The button sits at the start of the text without floating (a floating button is covered by
        // the text after it in mail apps and cannot be clicked).
        $this->assertMatchesRegularExpression('/<table class="action" width="100%"[^>]*>\s*<tr>\s*<td align="right"/', $html);
        $this->assertDoesNotMatchRegularExpression('/<table class="action"[^>]*align=/', $html);
    }

    public function test_staff_send_themselves_a_template_in_the_chosen_language(): void
    {
        Notification::fake();
        $owner = $this->staff('owner');

        $this->actingAsStaff($owner)->from(route('admin.email-templates.index'))
            ->post(route('admin.email-templates.test', 'verify_email'), ['locale' => 'ar'])
            ->assertRedirect(route('admin.email-templates.index'))->assertSessionHas('status', 'test-sent');

        Notification::assertSentOnDemand(EmailTemplateTest::class, function (EmailTemplateTest $notification, array $channels, object $notifiable) use ($owner): bool {
            // Sent in Arabic (the layout follows the notification's language), with Arabic examples.
            return $notifiable->routes['mail'] === $owner->email && $notification->locale === 'ar'
                && str_contains((string) $notification->message->greeting, 'سارة');
        });

        $this->actingAsStaff($owner)->post(route('admin.email-templates.test', 'no_such_template'))->assertNotFound();
        $this->actingAsStaff($this->staff('translator'))->post(route('admin.email-templates.test', 'verify_email'))->assertForbidden();
    }

    public function test_the_support_inbox_shows_the_selected_conversation_and_reopens_resolved_ones(): void
    {
        $conversation = SupportConversation::factory()->message('Fixture question text for support.')->create();
        $support = $this->staff('support');

        $this->actingAsStaff($support)->get(route('admin.support.index'))->assertOk()
            ->assertSee('data-test="support-conversation"', false)->assertSee('Fixture question text for support.');

        $this->actingAsStaff($support)->post(route('admin.support.status', $conversation), ['status' => 'resolved']);
        $this->assertTrue($conversation->fresh()->isResolved());
        $this->actingAsStaff($support)->post(route('admin.support.status', $conversation), ['status' => 'open']);
        $this->assertFalse($conversation->fresh()->isResolved());
        $this->assertDatabaseHas('audit_logs', ['action' => 'support.status']);
    }
}
