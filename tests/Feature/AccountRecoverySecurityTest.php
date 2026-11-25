<?php

namespace Tests\Feature;

use App\Extension\ExtensionPairingService;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Password;
use Laravel\Socialite\Contracts\Provider;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use Mockery;
use Tests\Concerns\ActsAsStaff;
use Tests\TestCase;

/**
 * Account recovery and sign-in changes that came out of the security audit (run 1): a password
 * reset or change also ends paired extensions, the email needs the password to change, Google
 * or Apple never merge into an account whose address was never confirmed, and second-factor
 * codes are limited per account. Fictional accounts (test data).
 */
class AccountRecoverySecurityTest extends TestCase
{
    use ActsAsStaff, RefreshDatabase;

    public function test_a_password_reset_or_change_signs_out_paired_extensions(): void
    {
        $member = User::factory()->create();
        $member->createToken(ExtensionPairingService::TOKEN_NAME, [ExtensionPairingService::ABILITY], now()->addDays(90));
        $member->createToken('other-token');

        $this->post(route('password.store'), [
            'token' => Password::broker()->createToken($member),
            'email' => $member->email,
            'password' => 'New-fixture-pass-1',
            'password_confirmation' => 'New-fixture-pass-1',
        ])->assertSessionHasNoErrors();

        $this->assertSame(0, $member->tokens()->where('name', ExtensionPairingService::TOKEN_NAME)->count());
        $this->assertSame(1, $member->tokens()->count(), 'only the extension sessions end');

        $member->createToken(ExtensionPairingService::TOKEN_NAME, [ExtensionPairingService::ABILITY], now()->addDays(90));
        $this->actingAs($member->fresh())->put(route('password.update'), [
            'current_password' => 'New-fixture-pass-1',
            'password' => 'Another-fixture-pass-2',
            'password_confirmation' => 'Another-fixture-pass-2',
        ]);
        $this->assertSame(0, $member->tokens()->where('name', ExtensionPairingService::TOKEN_NAME)->count());
    }

    public function test_changing_the_email_needs_the_current_password(): void
    {
        $member = User::factory()->create(['email' => 'owner@example.test']);

        $this->actingAs($member)->patch(route('profile.update'), ['name' => $member->name, 'email' => 'someone-else@example.test'])
            ->assertSessionHasErrors('current_password');
        $this->assertSame('owner@example.test', $member->fresh()->email);

        $this->actingAs($member)->patch(route('profile.update'), ['name' => $member->name, 'email' => 'someone-else@example.test', 'current_password' => 'wrong'])
            ->assertSessionHasErrors('current_password');

        $this->actingAs($member)->patch(route('profile.update'), ['name' => $member->name, 'email' => 'new-owner@example.test', 'current_password' => 'password'])
            ->assertSessionHasNoErrors();
        $this->assertSame('new-owner@example.test', $member->fresh()->email);

        // Changing only the name needs no password.
        $this->actingAs($member->fresh())->patch(route('profile.update'), ['name' => 'Fixture Renamed', 'email' => 'new-owner@example.test'])
            ->assertSessionHasNoErrors();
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
