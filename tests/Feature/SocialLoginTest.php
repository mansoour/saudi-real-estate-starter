<?php

namespace Tests\Feature;

use App\Models\SocialAccount;
use App\Models\User;
use App\Notifications\LoginCodeNotification;
use App\Services\Auth\SocialProviders;
use App\Settings\SettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Laravel\Socialite\Contracts\Provider;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use Mockery;
use Tests\TestCase;

class SocialLoginTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.google.client_id' => 'fixture.apps.googleusercontent.com', 'services.google.client_secret' => 'fixture-secret']);
    }

    /**
     * Google answers with this person (fixture data).
     */
    private function googleReturns(string $id, string $email, bool $verified = true, string $name = 'Fixture Student'): void
    {
        $user = (new SocialiteUser)->setRaw(['email_verified' => $verified])->map(['id' => $id, 'email' => $email, 'name' => $name]);
        $provider = Mockery::mock(Provider::class);
        $provider->shouldReceive('user')->andReturn($user);
        Socialite::shouldReceive('driver')->with('google')->andReturn($provider);
    }

    public function test_a_signed_in_member_links_google_from_security_and_unlinks_it(): void
    {
        $member = User::factory()->create(['email' => 'member@example.test']);
        $this->googleReturns('google-123', 'other-address@example.test');

        $this->actingAs($member)->get(route('social.callback', 'google'))->assertRedirect(route('account.security'));
        $this->assertDatabaseHas('social_accounts', ['user_id' => $member->id, 'provider' => 'google', 'provider_user_id' => 'google-123']);
        $this->assertAuthenticatedAs($member);
        $this->actingAs($member)->get(route('account.security'))->assertOk()->assertSee('data-test="unlink-google"', false);

        $this->actingAs($member)->delete(route('social.unlink', 'google'))->assertRedirect(route('account.security'));
        $this->assertDatabaseMissing('social_accounts', ['user_id' => $member->id, 'provider' => 'google']);
    }

    public function test_a_google_account_already_linked_to_someone_else_is_not_moved(): void
    {
        $owner = User::factory()->create();
        SocialAccount::query()->create(['user_id' => $owner->id, 'provider' => 'google', 'provider_user_id' => 'google-123', 'email' => 'owner@example.test']);
        $member = User::factory()->create();
        $this->googleReturns('google-123', 'owner@example.test');

        $this->actingAs($member)->get(route('social.callback', 'google'))->assertRedirect(route('account.security'))->assertSessionHas('social-error', 'auth.social.taken');
        $this->assertDatabaseHas('social_accounts', ['user_id' => $owner->id, 'provider_user_id' => 'google-123']);
    }

    public function test_apples_cross_site_post_continues_as_a_same_site_get(): void
    {
        config(['services.apple' => ['client_id' => 'x', 'team_id' => 'x', 'key_id' => 'x', 'private_key' => 'x']]);

        $redirect = $this->post(route('social.callback', 'apple'), ['code' => 'fixture-code', 'state' => 'fixture-state'])->assertRedirect()->headers->get('Location');

        parse_str((string) parse_url((string) $redirect, PHP_URL_QUERY), $query);
        $this->assertSame(['code' => 'fixture-code', 'state' => 'fixture-state'], Cache::get('social-resume:'.$query['resume']));
    }

    public function test_the_buttons_show_only_for_providers_with_keys(): void
    {
        $this->get('/login')->assertOk()->assertSee('data-test="social-google"', false)->assertDontSee('data-test="social-apple"', false);

        config(['services.google.client_id' => null]);
        $this->get('/login')->assertDontSee('data-test="social-buttons"', false);
        $this->get('/auth/google/redirect')->assertNotFound();
    }

    public function test_someone_new_accepts_the_terms_before_their_account_is_made(): void
    {
        $this->googleReturns('g-1', 'New.Student@Example.test');

        $this->get('/auth/google/callback')->assertRedirect(route('social.confirm'));
        $this->assertSame(0, User::query()->count());
        $this->get(route('social.confirm'))->assertOk()->assertSee('new.student@example.test');

        $this->post(route('social.confirm'), ['name' => 'Fixture Student'])->assertSessionHasErrors('terms');
        $this->post(route('social.confirm'), ['name' => 'Fixture Student', 'terms' => '1'])->assertRedirect(route('dashboard', absolute: false));

        $user = User::query()->sole();
        $this->assertAuthenticatedAs($user);
        $this->assertSame('new.student@example.test', $user->email);
        $this->assertNotNull($user->email_verified_at);
        $this->assertNotNull($user->terms_accepted_at);
        $this->assertSame('google', $user->signup_method);
        $this->assertTrue(SocialAccount::query()->where(['user_id' => $user->id, 'provider' => 'google', 'provider_user_id' => 'g-1'])->exists());
    }

    public function test_an_account_made_with_google_creates_a_password_before_unlinking_it(): void
    {
        $this->googleReturns('g-9', 'only.google@example.test');
        $this->get('/auth/google/callback');
        $this->post(route('social.confirm'), ['name' => 'Fixture Student', 'terms' => '1']);
        $user = User::query()->sole();
        $this->assertFalse($user->hasOwnPassword());

        // Unlinking the only way in is refused until there is a password.
        $this->delete(route('social.unlink', 'google'))->assertRedirect(route('account.security'))->assertSessionHas('social-error', 'account.linked.needs_password');
        $this->assertTrue(SocialAccount::query()->where('user_id', $user->id)->exists());
        $this->get(route('account.security'))->assertSee('data-test="create-password-note"', false);

        // No current password is asked for the first one, but a code sent to the account's email is.
        $this->put(route('password.update'), ['password' => 'Fixture-pass-2026', 'password_confirmation' => 'Fixture-pass-2026'])->assertSessionHasErrorsIn('updatePassword', 'code');
        Notification::fake();
        $this->post(route('password.code'), ['channel' => 'email'])->assertSessionHas('status', 'password-code-sent');
        $code = '';
        Notification::assertSentOnDemand(LoginCodeNotification::class, function (LoginCodeNotification $notification) use (&$code): bool {
            $code = $notification->code;

            return true;
        });
        $this->put(route('password.update'), ['code' => '000000', 'password' => 'Fixture-pass-2026', 'password_confirmation' => 'Fixture-pass-2026'])->assertSessionHasErrorsIn('updatePassword', 'code');
        $this->put(route('password.update'), ['code' => $code, 'password' => 'Fixture-pass-2026', 'password_confirmation' => 'Fixture-pass-2026'])->assertSessionHasNoErrors();
        $this->assertTrue($user->fresh()->hasOwnPassword());

        $this->delete(route('social.unlink', 'google'))->assertSessionHas('status', 'social-unlinked');
        $this->assertFalse(SocialAccount::query()->where('user_id', $user->id)->exists());
        // From now on, changing it needs the current one.
        $this->put(route('password.update'), ['password' => 'Fixture-pass-2027', 'password_confirmation' => 'Fixture-pass-2027'])->assertSessionHasErrorsIn('updatePassword', 'current_password');
    }

    public function test_apples_private_email_is_pointed_out(): void
    {
        $user = User::factory()->create(['email' => 'fixture123@privaterelay.appleid.com']);

        $this->actingAs($user)->get(route('account.security'))->assertSee('data-test="private-relay-note"', false);
        $this->actingAs(User::factory()->create())->get(route('account.security'))->assertDontSee('data-test="private-relay-note"', false);
    }

    public function test_an_account_with_the_same_verified_email_is_linked_and_a_linked_one_signs_straight_in(): void
    {
        $existing = User::factory()->create(['email' => 'member@example.test']);
        $this->googleReturns('g-2', 'member@example.test');

        $this->get('/auth/google/callback')->assertRedirect(route('dashboard', absolute: false));
        $this->assertAuthenticatedAs($existing);
        $this->assertSame(1, SocialAccount::query()->where('user_id', $existing->id)->count());

        // Later, even with a different email at Google, the link signs them in.
        auth()->logout();
        $this->googleReturns('g-2', 'changed@example.test');
        $this->get('/auth/google/callback')->assertRedirect(route('dashboard', absolute: false));
        $this->assertAuthenticatedAs($existing);
        $this->assertSame(1, User::query()->count());
    }

    public function test_an_unverified_email_is_not_trusted(): void
    {
        User::factory()->create(['email' => 'member@example.test']);
        $this->googleReturns('g-3', 'member@example.test', verified: false);

        $this->get('/auth/google/callback')->assertRedirect(route('login'))->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->assertSame(0, SocialAccount::query()->count());
    }

    public function test_two_factor_sign_in_still_asks_for_its_code(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['two_factor_secret' => 'FIXTURESECRET', 'two_factor_confirmed_at' => now()])->save();
        SocialAccount::query()->create(['user_id' => $user->id, 'provider' => 'google', 'provider_user_id' => 'g-4', 'email' => $user->email]);
        $this->googleReturns('g-4', $user->email);

        $this->get('/auth/google/callback')->assertRedirect(route('two-factor.login'));
        $this->assertGuest();
    }

    public function test_no_new_accounts_while_registration_is_closed(): void
    {
        app(SettingsService::class)->update(['security.registration_open' => false], User::factory()->create());
        $this->googleReturns('g-5', 'someone@example.test');

        $this->get('/auth/google/callback')->assertRedirect(route('login'))->assertSessionHasErrors('email');
        $this->assertSame(1, User::query()->count());
    }

    public function test_a_failed_answer_goes_back_to_sign_in(): void
    {
        $provider = Mockery::mock(Provider::class);
        $provider->shouldReceive('user')->andThrow(new \RuntimeException('invalid state'));
        Socialite::shouldReceive('driver')->with('google')->andReturn($provider);

        $this->get('/auth/google/callback')->assertRedirect(route('login'))->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_apple_needs_all_four_keys_and_a_pasted_one_line_key_is_rebuilt(): void
    {
        $providers = app(SocialProviders::class);
        config(['services.apple.client_id' => 'sa.saas.signin', 'services.apple.team_id' => 'ABCDE12345', 'services.apple.key_id' => 'KEY1234567']);
        $this->assertFalse($providers->configured('apple'));

        config(['services.apple.private_key' => '-----BEGIN PRIVATE KEY----- '.str_repeat('A', 70).' -----END PRIVATE KEY-----']);
        $this->assertTrue($providers->configured('apple'));
        $this->assertSame('-----BEGIN PRIVATE KEY-----
'.str_repeat('A', 64).'
AAAAAA
-----END PRIVATE KEY-----
', SocialProviders::pem((string) config('services.apple.private_key')));
    }

    public function test_linked_sign_ins_are_in_the_data_export(): void
    {
        $user = User::factory()->create();
        SocialAccount::query()->create(['user_id' => $user->id, 'provider' => 'google', 'provider_user_id' => 'g-6', 'email' => $user->email]);

        $data = json_decode($this->actingAs($user)->get(route('account.export'))->assertOk()->streamedContent(), true);

        $this->assertSame('google', $data['sign_in_providers'][0]['provider']);
        $this->assertArrayNotHasKey('provider_user_id', $data['sign_in_providers'][0]);
    }

    public function test_a_sign_in_started_inside_the_app_returns_there(): void
    {
        $this->get('/auth/google/redirect?return=/app/start');
        $this->assertSame(url('/app/start'), session('url.intended'));

        // Only app addresses are kept.
        session()->forget('url.intended');
        $this->get('/auth/google/redirect?return=https://evil.example/app');
        $this->assertNull(session('url.intended'));
    }
}
