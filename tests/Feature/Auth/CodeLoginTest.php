<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Notifications\LoginCodeNotification;
use App\Settings\SettingsService;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class CodeLoginTest extends TestCase
{
    use RefreshDatabase;

    /** The last phone code the log sender wrote. */
    private ?string $loggedCode = null;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        Event::listen(MessageLogged::class, function (MessageLogged $logged): void {
            if (preg_match('/^Login code for \+\d+: (\d{6})$/', $logged->message, $match)) {
                $this->loggedCode = $match[1];
            }
        });
    }

    private function emailCode(string $email): string
    {
        $code = null;
        Notification::assertSentTo(new AnonymousNotifiable, LoginCodeNotification::class, function (LoginCodeNotification $notification, array $channels, AnonymousNotifiable $notifiable) use ($email, &$code): bool {
            if (($notifiable->routes['mail'] ?? null) !== $email) {
                return false;
            }
            $code = $notification->code;

            return true;
        });

        return (string) $code;
    }

    public function test_a_new_customer_signs_up_with_a_phone_code_and_gives_an_email(): void
    {
        $this->postJson(route('login.code.send'), ['channel' => 'phone', 'destination' => '0598765432'])
            ->assertOk()->assertJsonPath('data.sent_to', '+966598765432');
        $this->assertNotNull($this->loggedCode);

        $this->postJson(route('login.code.verify'), ['code' => $this->loggedCode])
            ->assertOk()->assertJsonPath('data.step', 'details')->assertJsonPath('data.ask', 'email');
        $this->assertGuest();

        $this->postJson(route('login.code.details'), ['first_name' => 'Fixture', 'last_name' => 'Customer', 'email' => 'Fixture@Example.test', 'marketing' => true])
            ->assertOk()->assertJsonPath('data.redirect', route('dashboard'));

        $user = User::query()->where('login_phone', '+966598765432')->sole();
        $this->assertAuthenticatedAs($user);
        $this->assertSame('Fixture Customer', $user->name);
        $this->assertSame('fixture@example.test', $user->email);
        $this->assertSame('+966598765432', $user->phone);
        $this->assertSame('phone', $user->signup_method);
        $this->assertTrue($user->marketing_opt_in);
        $this->assertNotNull($user->terms_accepted_at);
    }

    public function test_a_new_customer_signs_up_with_an_email_code_and_gives_a_phone(): void
    {
        $this->postJson(route('login.code.send'), ['channel' => 'email', 'destination' => 'New@Example.test'])->assertOk();
        $code = $this->emailCode('new@example.test');

        $this->postJson(route('login.code.verify'), ['code' => $code])->assertJsonPath('data.ask', 'phone');
        $this->postJson(route('login.code.details'), ['first_name' => 'Fixture', 'last_name' => 'Buyer', 'phone' => '0551234567'])->assertOk();

        $user = User::query()->where('email', 'new@example.test')->sole();
        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($user->email_verified_at);
        $this->assertSame('+966551234567', $user->phone);
        // A phone given after an email is a contact number, not a way to sign in.
        $this->assertNull($user->login_phone);
        $this->assertFalse($user->marketing_opt_in);
    }

    public function test_an_existing_account_signs_straight_in(): void
    {
        $byEmail = User::factory()->unverified()->create(['email' => 'member@example.test']);
        $this->postJson(route('login.code.send'), ['channel' => 'email', 'destination' => 'member@example.test']);
        $this->postJson(route('login.code.verify'), ['code' => $this->emailCode('member@example.test')])
            ->assertOk()->assertJsonPath('data.redirect', route('dashboard'));
        $this->assertAuthenticatedAs($byEmail);
        $this->assertNotNull($byEmail->fresh()->email_verified_at);

        $this->post(route('logout'));
        $byPhone = User::factory()->create();
        $byPhone->forceFill(['login_phone' => '+966598765400'])->save();
        $this->postJson(route('login.code.send'), ['channel' => 'phone', 'destination' => '+966598765400']);
        $this->postJson(route('login.code.verify'), ['code' => $this->loggedCode])->assertJsonPath('data.redirect', route('dashboard'));
        $this->assertAuthenticatedAs($byPhone);
    }

    public function test_two_step_sign_in_still_asks_for_its_code(): void
    {
        $user = User::factory()->create(['email' => 'member@example.test']);
        $user->forceFill(['two_factor_secret' => 'FIXTURESECRET', 'two_factor_confirmed_at' => now()])->save();

        $this->postJson(route('login.code.send'), ['channel' => 'email', 'destination' => 'member@example.test']);
        $this->postJson(route('login.code.verify'), ['code' => $this->emailCode('member@example.test')])
            ->assertJsonPath('data.redirect', route('two-factor.login'));
        $this->assertGuest();
    }

    public function test_a_wrong_code_fails_and_too_many_tries_lock_the_code(): void
    {
        $this->postJson(route('login.code.send'), ['channel' => 'phone', 'destination' => '0598765432']);
        $wrong = $this->loggedCode === '000000' ? '111111' : '000000';

        foreach (range(1, 5) as $try) {
            $this->postJson(route('login.code.verify'), ['code' => $wrong])->assertJsonValidationErrors('code');
        }
        // The right code no longer works after five wrong tries.
        $this->postJson(route('login.code.verify'), ['code' => $this->loggedCode])->assertJsonValidationErrors('code');
        $this->assertGuest();
    }

    public function test_an_expired_code_fails(): void
    {
        $this->postJson(route('login.code.send'), ['channel' => 'phone', 'destination' => '0598765432']);

        $this->travel(11)->minutes();

        $this->postJson(route('login.code.verify'), ['code' => $this->loggedCode])->assertJsonValidationErrors('code');
        $this->postJson(route('login.code.details'), ['first_name' => 'A', 'last_name' => 'B', 'email' => 'a@example.test'])
            ->assertJsonValidationErrors('first_name');
        $this->assertSame(0, User::query()->count());
    }

    public function test_sending_is_limited_and_addresses_are_checked(): void
    {
        $this->postJson(route('login.code.send'), ['channel' => 'phone', 'destination' => '12'])->assertJsonValidationErrors('destination');
        $this->postJson(route('login.code.send'), ['channel' => 'email', 'destination' => 'not-an-email'])->assertJsonValidationErrors('destination');

        $this->postJson(route('login.code.send'), ['channel' => 'phone', 'destination' => '0598765432'])->assertOk();
        $this->postJson(route('login.code.send'), ['channel' => 'phone', 'destination' => '0598765432'])->assertJsonValidationErrors('destination');
    }

    /** As on a live server (outside tests, forms carry their CSRF token). */
    private function onAServer(): void
    {
        $this->app->detectEnvironment(fn (): string => 'production');
        $this->withoutMiddleware(PreventRequestForgery::class);
    }

    public function test_phone_codes_need_a_sender_outside_development(): void
    {
        $this->onAServer();

        $this->postJson(route('login.code.send'), ['channel' => 'phone', 'destination' => '0598765432'])->assertJsonValidationErrors('destination');
        $this->get('/')->assertSee('phoneAvailable\\u0022:false', false);
    }

    public function test_tawked_sends_and_checks_the_phone_code(): void
    {
        $this->onAServer();
        config(['services.tawked.key' => 'tk_test_fixture0000000000']);
        Http::fake([
            'tawked.com/v1/verify/start' => Http::response(['id' => 'fixture-verification', 'status' => 'pending', 'expires_at' => now()->addMinutes(5)->toIso8601String()], 201),
            'tawked.com/v1/verify/check' => Http::sequence()
                ->push(['verified' => false, 'status' => 'invalid_code', 'attempts_remaining' => 2])
                ->push(['verified' => true, 'status' => 'verified']),
        ]);
        // Tawked reaches Saudi, Kuwaiti, Qatari and Omani phones only: the overlay offers just those.
        $page = $this->get('/')->getContent();
        $codeDials = substr($page, strpos($page, 'id="auth-dial"'), 1000);
        $codeDials = substr($codeDials, 0, strpos($codeDials, '</select>'));
        $this->assertStringContainsString('+965 KW', $codeDials);
        $this->assertStringNotContainsString('+971 AE', $codeDials);

        $this->postJson(route('login.code.send'), ['channel' => 'phone', 'destination' => '0598765432'])->assertOk();
        $this->postJson(route('login.code.verify'), ['code' => '111111'])->assertJsonValidationErrors('code');
        $this->postJson(route('login.code.verify'), ['code' => '482913'])->assertJsonPath('data.step', 'details');

        Http::assertSent(fn ($request) => $request->url() === 'https://tawked.com/v1/verify/start'
            && $request->hasHeader('Authorization', 'Bearer tk_test_fixture0000000000')
            && $request['to'] === '+966598765432' && $request['lang'] === 'en' && $request->hasHeader('Idempotency-Key'));
        Http::assertSent(fn ($request) => $request->url() === 'https://tawked.com/v1/verify/check'
            && $request['id'] === 'fixture-verification' && $request['code'] === '482913');
        $this->assertNull($this->loggedCode);
    }

    public function test_a_number_tawked_refuses_asks_for_the_email_instead(): void
    {
        config(['services.tawked.key' => 'tk_test_fixture0000000000']);
        Http::fake(['tawked.com/v1/verify/start' => Http::sequence()
            ->push(['error' => 'invalid_destination'], 422)
            ->push(['error' => 'insufficient_credits'], 402)
            ->push(['error' => 'rate_limited'], 429, ['Retry-After' => '1800'])]);

        $this->postJson(route('login.code.send'), ['channel' => 'phone', 'destination' => '+97150123456'])
            ->assertJsonValidationErrors(['destination' => __('auth.code_login.phone_unsupported')]);
        $this->postJson(route('login.code.send'), ['channel' => 'phone', 'destination' => '0598765432'])
            ->assertJsonValidationErrors(['destination' => __('auth.code_login.unavailable')]);
        $this->postJson(route('login.code.send'), ['channel' => 'phone', 'destination' => '0598765432'])
            ->assertJsonValidationErrors(['destination' => __('auth.code_login.wait', ['seconds' => 1800])]);
    }

    public function test_the_other_address_is_required_and_must_be_free(): void
    {
        User::factory()->create(['email' => 'taken@example.test']);
        $this->postJson(route('login.code.send'), ['channel' => 'phone', 'destination' => '0598765432']);
        $this->postJson(route('login.code.verify'), ['code' => $this->loggedCode]);

        $this->postJson(route('login.code.details'), ['first_name' => 'Fixture', 'last_name' => 'Customer'])->assertJsonValidationErrors('email');
        $this->postJson(route('login.code.details'), ['first_name' => 'Fixture', 'last_name' => 'Customer', 'email' => 'taken@example.test'])->assertJsonValidationErrors('email');
        $this->assertGuest();
    }

    public function test_no_account_is_created_while_registration_is_closed(): void
    {
        app(SettingsService::class)->update(['security.registration_open' => false], User::factory()->create());
        $this->postJson(route('login.code.send'), ['channel' => 'email', 'destination' => 'new@example.test']);

        $this->postJson(route('login.code.verify'), ['code' => $this->emailCode('new@example.test')])->assertJsonValidationErrors('code');
        $this->postJson(route('login.code.details'), ['first_name' => 'A', 'last_name' => 'B', 'phone' => '0551234567'])->assertJsonValidationErrors('first_name');
        $this->assertSame(0, User::query()->where('email', 'new@example.test')->count());
    }

    public function test_guests_get_the_overlay_and_members_do_not(): void
    {
        $this->get('/')->assertSee('data-test="auth-overlay"', false)->assertSee('data-auth-open', false);

        $this->actingAs(User::factory()->create())->get('/')->assertDontSee('data-test="auth-overlay"', false);
    }
}
