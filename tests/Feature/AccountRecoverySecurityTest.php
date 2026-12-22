<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\LoginCodeNotification;
use App\Notifications\MemberNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Laravel\Socialite\Contracts\Provider;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use Mockery;
use Tests\Concerns\ActsAsStaff;
use Tests\TestCase;

/**
 * Account recovery and sign-in changes that came out of the security audit (run 1): the email
 * needs the password and a code to change, Google
 * or Apple never merge into an account whose address was never confirmed, and second-factor
 * codes are limited per account. Fictional accounts (test data).
 */
class AccountRecoverySecurityTest extends TestCase
{
    use ActsAsStaff, RefreshDatabase;

    public function test_changing_the_email_needs_the_password_and_a_code_sent_to_the_new_one(): void
    {
        Notification::fake();
        $member = User::factory()->create(['email' => 'owner@example.test']);
        $this->actingAs($member);

        // The profile form no longer changes the email.
        $this->patch(route('profile.update'), ['name' => $member->name, 'email' => 'someone-else@example.test'])->assertSessionHasNoErrors();
        $this->assertSame('owner@example.test', $member->fresh()->email);

        $this->post(route('account.contact.send'), ['field' => 'email', 'value' => 'new-owner@example.test', 'current_password' => 'wrong'])
            ->assertSessionHasErrorsIn('contactChange', 'current_password');
        $this->post(route('account.contact.send'), ['field' => 'email', 'value' => 'new-owner@example.test', 'current_password' => 'password'])
            ->assertSessionHas('status', 'contact-code-sent');
        $code = '';
        Notification::assertSentOnDemand(LoginCodeNotification::class, function (LoginCodeNotification $notification, array $channels, object $notifiable) use (&$code): bool {
            $code = $notification->code;

            return $notifiable->routes['mail'] === 'new-owner@example.test';
        });

        $this->post(route('account.contact.confirm'), ['code' => '000000'])->assertSessionHasErrorsIn('contactChange', 'code');
        $this->assertSame('owner@example.test', $member->fresh()->email);
        $this->post(route('account.contact.confirm'), ['code' => $code])->assertSessionHas('status', 'contact-updated');
        $this->assertSame('new-owner@example.test', $member->fresh()->email);
        $this->assertNotNull($member->fresh()->email_verified_at);
        // The account's previous address hears about it (the notice goes before the change).
        Notification::assertSentTo($member, MemberNotification::class, fn ($notification) => ($notification->params['event'] ?? null) === 'email_changed');
    }

    public function test_changing_the_phone_needs_a_code_to_the_new_number_which_then_signs_in(): void
    {
        Notification::fake();
        $code = null;
        Event::listen(MessageLogged::class, function ($logged) use (&$code): void {
            if (preg_match('/^Login code for \+\d+: (\d{6})$/', $logged->message, $match)) {
                $code = $match[1];
            }
        });
        $member = User::factory()->create(['phone' => '+966500000001']);
        User::factory()->create(['login_phone' => '+966500000009']);
        $this->actingAs($member);

        $this->post(route('account.contact.send'), ['field' => 'phone', 'value' => '0500000009', 'current_password' => 'password'])->assertSessionHasErrorsIn('contactChange', 'value');
        $this->post(route('account.contact.send'), ['field' => 'phone', 'value' => '0551234567', 'current_password' => 'password'])->assertSessionHas('status', 'contact-code-sent');
        $this->assertNotNull($code);
        $this->post(route('account.contact.confirm'), ['code' => $code])->assertSessionHas('status', 'contact-updated');

        $member->refresh();
        $this->assertSame(['+966551234567', '+966551234567'], [$member->phone, $member->login_phone]);
        Notification::assertSentTo($member, MemberNotification::class, fn ($notification) => ($notification->params['event'] ?? null) === 'phone_changed');
    }

    public function test_without_a_password_the_email_and_phone_cannot_be_changed(): void
    {
        $member = User::factory()->create(['password_set_at' => null]);

        $this->actingAs($member)->get(route('account.security'))->assertOk()->assertSee('data-test="contact-needs-password"', false);
        $this->post(route('account.contact.send'), ['field' => 'email', 'value' => 'other@example.test', 'current_password' => 'password'])->assertForbidden();
    }

    public function test_google_sign_in_does_not_merge_into_an_account_whose_email_was_never_confirmed(): void
    {
        config(['services.google.client_id' => 'fixture.apps.googleusercontent.com', 'services.google.client_secret' => 'fixture-secret']);
        $preRegistered = User::factory()->unverified()->create(['email' => 'victim@example.test']);
        $social = (new SocialiteUser)->setRaw(['email_verified' => true])->map(['id' => 'g-victim', 'email' => 'victim@example.test', 'name' => 'Fixture Victim']);
        $provider = Mockery::mock(Provider::class);
        $provider->shouldReceive('user')->andReturn($social);
        Socialite::shouldReceive('driver')->with('google')->andReturn($provider);

        $this->get(route('social.callback', 'google'))->assertRedirect();

        $this->assertGuest();
        $this->assertDatabaseMissing('social_accounts', ['user_id' => $preRegistered->id]);
    }

    public function test_second_factor_codes_are_limited_per_account_across_addresses(): void
    {
        $staff = $this->staff('owner');
        $this->post('/login', ['email' => $staff->email, 'password' => 'password'])->assertRedirect(route('two-factor.login'));

        foreach (range(1, 5) as $i) {
            $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.'.$i])
                ->post(route('two-factor.login.store'), ['code' => '000000'])->assertSessionHasErrors('code');
        }

        // A sixth guess from a new address is refused: the limit follows the account.
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.99'])
            ->post(route('two-factor.login.store'), ['code' => '000000'])->assertStatus(429);
        $this->assertGuest();
    }
}
