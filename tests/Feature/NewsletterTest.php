<?php

namespace Tests\Feature;

use App\Mail\NewsletterConfirmMail;
use App\Mail\NewsletterIssueMail;
use App\Models\NewsletterSubscriber;
use App\Models\User;
use App\Notifications\MemberNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\ActsAsStaff;
use Tests\TestCase;

class NewsletterTest extends TestCase
{
    use ActsAsStaff, RefreshDatabase;

    public function test_a_visitor_subscribes_confirms_and_unsubscribes_from_the_emails_link(): void
    {
        Mail::fake();

        $this->post(route('newsletter.subscribe'), ['email' => 'Visitor@Example.test'])->assertRedirect(route('newsletter.show'))->assertSessionHas('newsletter', 'confirm');
        $subscriber = NewsletterSubscriber::query()->sole();
        $this->assertSame('visitor@example.test', $subscriber->email);
        $this->assertSame('pending', $subscriber->status());
        Mail::assertSent(NewsletterConfirmMail::class, fn ($mail) => $mail->hasTo('visitor@example.test'));

        $this->get(route('newsletter.confirm', $subscriber->token))->assertOk()->assertSee('data-test="newsletter-confirmed"', false);
        $this->assertSame('active', $subscriber->fresh()->status());
        $this->post(route('newsletter.subscribe'), ['email' => 'visitor@example.test'])->assertSessionHas('newsletter', 'already');

        // The page from the email's footer: a button cancels, no sign-in needed.
        $this->get(route('newsletter.unsubscribe', $subscriber->token))->assertOk()->assertSee('data-test="newsletter-unsubscribe-button"', false);
        $this->post(route('newsletter.unsubscribe.store', $subscriber->token))->assertOk()->assertSee('data-test="newsletter-unsubscribed"', false);
        $this->assertSame('unsubscribed', $subscriber->fresh()->status());
        $this->get(route('newsletter.unsubscribe', 'not-a-real-token-but-long-enough-to-match-1234'))->assertNotFound();
    }

    public function test_a_members_choice_is_the_same_list_both_ways(): void
    {
        $member = User::factory()->create();

        $this->actingAs($member)->put(route('notifications.preferences'), ['marketing_opt_in' => '1'])->assertRedirect();
        $subscriber = NewsletterSubscriber::query()->where('user_id', $member->id)->sole();
        $this->assertSame('active', $subscriber->status());

        // Leaving from the newsletter email unticks it in the member's notification settings.
        $this->post(route('newsletter.unsubscribe.store', $subscriber->token))->assertOk();
        $this->assertFalse($member->fresh()->marketing_opt_in);

        // A signed-in member subscribing with their own email needs no confirmation email.
        Mail::fake();
        $this->actingAs($member->fresh())->post(route('newsletter.subscribe'), ['email' => $member->email])->assertSessionHas('newsletter', 'subscribed');
        Mail::assertNothingSent();
        $this->assertTrue($member->fresh()->marketing_opt_in);
        $this->assertSame('active', $subscriber->fresh()->status());
    }

    public function test_a_newsletter_announcement_reaches_members_and_confirmed_visitors_with_an_unsubscribe_link(): void
    {
        Mail::fake();
        $member = User::factory()->create();
        $member->setMarketingOptIn(true);
        NewsletterSubscriber::query()->create(['email' => 'visitor@example.test', 'locale' => 'en', 'source' => 'website', 'token' => str_repeat('a', 48), 'confirmed_at' => now()]);
        NewsletterSubscriber::query()->create(['email' => 'pending@example.test', 'locale' => 'en', 'source' => 'website', 'token' => str_repeat('b', 48)]);

        $this->actingAsStaff($this->staff('owner'))->post(route('admin.announcements.store'), [
            'title' => ['en' => 'Fixture news', 'ar' => 'خبر تجريبي'], 'body' => ['en' => 'Fixture body.'], 'audience' => 'newsletter', 'send_email' => '1',
        ])->assertRedirect();

        Mail::assertQueued(NewsletterIssueMail::class, 1);
        Mail::assertQueued(NewsletterIssueMail::class, fn ($mail) => $mail->hasTo('visitor@example.test') && str_contains($mail->render(), route('newsletter.unsubscribe', str_repeat('a', 48))));
        $this->assertSame(1, $member->notifications()->count());

        $html = (string) (new MemberNotification('announcement', ['announcement' => 1]))->toMail($member->fresh())->render();
        $this->assertStringContainsString($member->newsletterSubscription->unsubscribeUrl(), $html);
    }

    public function test_staff_see_the_list_and_how_members_heard_about_us(): void
    {
        $staff = $this->staff('owner');
        User::factory()->create(['referral_source' => 'friend']);
        User::factory()->create(['referral_source' => 'friend']);
        User::factory()->create(['referral_source' => 'search']);
        NewsletterSubscriber::query()->create(['email' => 'visitor@example.test', 'locale' => 'en', 'source' => 'website', 'token' => str_repeat('c', 48), 'confirmed_at' => now()]);

        $this->actingAsStaff($staff)->get(route('admin.newsletter.index'))->assertOk()->assertSee('visitor@example.test');
        $this->actingAsStaff($staff)->get(route('admin.newsletter.export'))->assertOk()->assertDownload();
        $this->actingAsStaff($staff)->get(route('admin.referrals.index'))->assertOk()
            ->assertSee('data-test="referral-friend"', false)->assertSee('2 · 67%')->assertDontSee('data-test="referral-off"', false);
        $this->actingAs(User::factory()->create())->get(route('admin.referrals.index'))->assertForbidden();
    }

    public function test_the_sign_up_form_asks_how_people_heard_about_us_by_default(): void
    {
        $this->get('/register')->assertOk()->assertSee('data-test="referral"', false);
    }
}
