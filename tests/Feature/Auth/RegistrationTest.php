<?php

namespace Tests\Feature\Auth;

use App\Jobs\SendAnnouncementJob;
use App\Models\User;
use App\Settings\SettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_screen_can_be_rendered(): void
    {
        $response = $this->get('/register');

        $response->assertStatus(200);
    }

    public function test_new_users_can_register(): void
    {
        $response = $this->post('/register', [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'phone_dial' => '+966',
            'phone' => '050 000 0000',
            'password' => 'Fixture-Pass-123!',
            'password_confirmation' => 'Fixture-Pass-123!',
            'terms' => 1,
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('dashboard', absolute: false));
        $user = User::query()->where('email', 'test@example.com')->sole();
        $this->assertNotNull($user->terms_accepted_at);
        // The mobile is kept with its country code, as a contact number (not one to sign in with).
        $this->assertSame('+966500000000', $user->phone);
        $this->assertNull($user->login_phone);
        // News and offers only when chosen.
        $this->assertFalse($user->marketing_opt_in);
        $this->assertNull($user->marketing_opt_in_at);
    }

    public function test_the_mobile_is_required_and_takes_the_chosen_country_code(): void
    {
        $details = ['name' => 'Fixture', 'email' => 'fixture@example.test', 'password' => 'Fixture-Pass-123!', 'password_confirmation' => 'Fixture-Pass-123!', 'terms' => 1];

        $this->get('/register')->assertSee('data-test="register-phone"', false)->assertSee('name="phone_dial"', false);
        $this->post('/register', $details)->assertSessionHasErrors('phone');
        $this->post('/register', [...$details, 'phone' => '12'])->assertSessionHasErrors('phone');
        $this->assertGuest();

        $this->post('/register', [...$details, 'phone_dial' => '+971', 'phone' => '050 123 4567'])->assertRedirect();
        $this->assertSame('+971501234567', User::query()->where('email', 'fixture@example.test')->value('phone'));
    }

    public function test_how_did_you_hear_about_us_follows_the_setting_and_its_choices(): void
    {
        $details = ['name' => 'Fixture', 'email' => 'fixture@example.test', 'phone' => '0500000000', 'password' => 'Fixture-Pass-123!', 'password_confirmation' => 'Fixture-Pass-123!', 'terms' => 1];
        app(SettingsService::class)->update(['security.referral_question' => false], User::factory()->create());
        $this->get('/register')->assertDontSee('data-test="referral"', false);

        app(SettingsService::class)->update(['security.referral_question' => true, 'security.referral_options' => ['friend', 'search']], User::factory()->create());

        $this->get('/register')->assertSee('data-test="referral"', false)->assertSee('value="friend"', false)->assertDontSee('value="ads"', false);
        $this->post('/register', [...$details, 'referral_source' => 'ads'])->assertSessionHasErrors('referral_source');
        $this->post('/register', [...$details, 'referral_source' => 'friend'])->assertRedirect();
        $this->assertSame('friend', User::query()->where('email', 'fixture@example.test')->value('referral_source'));
    }

    public function test_the_terms_must_be_accepted_and_news_is_opt_in(): void
    {
        $details = ['name' => 'Fixture', 'email' => 'fixture@example.test', 'phone' => '0500000000', 'password' => 'Fixture-Pass-123!', 'password_confirmation' => 'Fixture-Pass-123!'];

        $this->get('/register')->assertSee('name="terms"', false)->assertSee('data-test="marketing-consent"', false);
        $this->post('/register', $details)->assertSessionHasErrors('terms');
        $this->assertGuest();

        $this->post('/register', [...$details, 'terms' => 1, 'marketing' => 1])->assertRedirect();
        $user = User::query()->where('email', 'fixture@example.test')->sole();
        $this->assertTrue($user->marketing_opt_in);
        $this->assertNotNull($user->marketing_opt_in_at);
    }

    public function test_members_change_their_newsletter_choice_with_their_notifications(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('notifications.settings'))->assertSee('data-test="newsletter-preference"', false);
        $this->actingAs($user)->put(route('notifications.preferences'), ['preferences' => [], 'marketing_opt_in' => 1])->assertRedirect();
        $this->assertTrue($user->fresh()->marketing_opt_in);
        $this->assertNotNull($user->fresh()->marketing_opt_in_at);

        $this->actingAs($user)->put(route('notifications.preferences'), ['preferences' => [], 'marketing_opt_in' => 0])->assertRedirect();
        $this->assertFalse($user->fresh()->marketing_opt_in);
        $this->assertNull($user->fresh()->marketing_opt_in_at);
    }

    public function test_announcements_can_go_to_newsletter_subscribers_only(): void
    {
        $subscriber = User::factory()->create(['marketing_opt_in' => true]);
        $other = User::factory()->create();

        $audience = SendAnnouncementJob::audience('newsletter')->pluck('id')->all();

        $this->assertContains($subscriber->id, $audience);
        $this->assertNotContains($other->id, $audience);
    }

    public function test_the_onboarding_form_signs_up_without_leaving_the_page(): void
    {
        $this->postJson('/register', ['phone' => '0500000000', 'name' => 'Fixture', 'email' => 'json@example.test', 'password' => 'Fixture-Pass-123!', 'password_confirmation' => 'Fixture-Pass-123!', 'terms' => 1])
            ->assertCreated()->assertJsonPath('data.signed_in', true);
        $this->assertAuthenticated();

        auth()->logout();
        $this->postJson('/register', ['phone' => '0500000000', 'name' => 'Fixture', 'email' => 'json2@example.test', 'password' => 'Fixture-Pass-123!', 'password_confirmation' => 'Fixture-Pass-123!'])
            ->assertUnprocessable()->assertJsonValidationErrors('terms');
    }

    public function test_sign_in_from_the_app_returns_there_but_never_to_another_site(): void
    {
        $user = User::factory()->create();

        $this->get('/login?return=/app/start')->assertOk();
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect(url('/app/start'));

        auth()->logout();
        $this->flushSession();
        $this->get('/login?return=https://evil.example/app')->assertOk();
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect(route('dashboard', absolute: false));
    }

    public function test_someone_who_signs_up_in_arabic_gets_every_email_in_arabic(): void
    {
        $this->get('/register?lang=ar')->assertOk();
        $this->post('/register', ['phone' => '0500000000', 'name' => 'Fixture Arabic', 'email' => 'ar@example.test', 'password' => 'Fixture-Pass-123!', 'password_confirmation' => 'Fixture-Pass-123!', 'terms' => 1]);
        $user = User::query()->where('email', 'ar@example.test')->sole();
        $this->assertSame('ar', $user->locale);

        // A later email, sent while the application speaks English (as the queue worker does).
        auth()->logout();
        app()->setLocale('en');
        Password::sendResetLink(['email' => 'ar@example.test']);

        $subjects = collect(app('mail.manager')->mailer()->getSymfonyTransport()->messages())->map(fn ($sent) => $sent->getOriginalMessage()->getSubject());
        $this->assertGreaterThanOrEqual(2, $subjects->count(), 'the verification email and the password reset');
        $subjects->each(fn (string $subject) => $this->assertMatchesRegularExpression('/\p{Arabic}/u', $subject, "In Arabic: {$subject}"));
    }
}
