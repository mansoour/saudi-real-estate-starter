<?php

namespace Tests\Feature;

use App\Models\User;
use App\Security\Totp;
use App\Services\Security\TwoFactorService;
use App\Settings\SettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ActsAsStaff;
use Tests\TestCase;

class SignInAndSecuritySettingsTest extends TestCase
{
    use ActsAsStaff, RefreshDatabase;

    /**
     * @param  array<string, mixed>  $values
     */
    private function settings(array $values): void
    {
        app(SettingsService::class)->update($values, User::factory()->create());
    }

    public function test_the_settings_page_shows_every_section_and_saves_per_language_text(): void
    {
        $owner = $this->staff('owner');

        $this->actingAsStaff($owner)->get(route('admin.settings.edit'))->assertOk()
            ->assertSee('data-test="settings-security"', false)->assertSee('data-test="settings-maintenance"', false)->assertSee('data-test="settings-appearance"', false);

        $this->actingAsStaff($owner)->put(route('admin.settings.update'), ['settings' => [
            'security_lockout_attempts' => '3',
            'maintenance_message' => ['en' => 'Fixture maintenance.', 'ar' => ''],
            'appearance_default_theme' => 'dark',
        ]])->assertSessionHasNoErrors();

        $settings = app(SettingsService::class);
        $this->assertSame(3, $settings->get('security.lockout_attempts'));
        $this->assertSame(['en' => 'Fixture maintenance.'], $settings->get('maintenance.message'));
        $this->assertSame('dark', $settings->get('appearance.default_theme'));

        $this->actingAsStaff($owner)->put(route('admin.settings.update'), ['settings' => ['appearance_default_theme' => 'purple']])
            ->assertSessionHasErrors('settings.appearance_default_theme');
    }

    public function test_password_rules_follow_the_settings(): void
    {
        $this->settings(['security.password_min_length' => 12, 'security.password_numbers' => true, 'security.password_mixed_case' => false, 'security.password_symbols' => false]);

        $this->post('/register', ['phone' => '0500000000', 'name' => 'Fixture', 'email' => 'fixture@example.test', 'password' => 'shortpass', 'password_confirmation' => 'shortpass', 'terms' => 1])
            ->assertSessionHasErrors('password');
        $this->post('/register', ['phone' => '0500000000', 'name' => 'Fixture', 'email' => 'fixture@example.test', 'password' => 'longenoughpassword', 'password_confirmation' => 'longenoughpassword', 'terms' => 1])
            ->assertSessionHasErrors('password'); // no number
        $this->post('/register', ['phone' => '0500000000', 'name' => 'Fixture', 'email' => 'fixture@example.test', 'password' => 'longenough4password', 'password_confirmation' => 'longenough4password', 'terms' => 1])
            ->assertSessionHasNoErrors();
    }

    public function test_sign_ups_can_be_paused(): void
    {
        $this->settings(['security.registration_open' => false]);

        $this->get('/register')->assertRedirect(route('login'));
        $this->post('/register', ['phone' => '0500000000', 'name' => 'Fixture', 'email' => 'fixture@example.test', 'password' => 'password-123', 'password_confirmation' => 'password-123', 'terms' => 1])
            ->assertRedirect(route('login'));
        $this->assertDatabaseMissing('users', ['email' => 'fixture@example.test']);
        $this->get('/about')->assertDontSee(route('register').'"', false);
    }

    public function test_an_account_locks_after_the_set_number_of_wrong_passwords_and_staff_can_unlock_it(): void
    {
        $this->settings(['security.lockout_attempts' => 3, 'security.lockout_minutes' => 30]);
        $user = User::factory()->create(['email' => 'member@example.test']);

        foreach (range(1, 3) as $attempt) {
            $this->post('/login', ['email' => 'member@example.test', 'password' => 'wrong-password']);
        }

        $this->assertTrue($user->fresh()->isLockedOut());
        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.account_locked']);

        // Even the right password is refused while locked.
        $this->post('/login', ['email' => 'member@example.test', 'password' => 'password'])->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->actingAsStaff($this->staff('owner'))->post(route('admin.members.unlock', $user))->assertRedirect();
        $this->assertFalse($user->fresh()->isLockedOut());
    }

    public function test_zero_attempts_never_locks(): void
    {
        $this->settings(['security.lockout_attempts' => 0]);
        $user = User::factory()->create(['email' => 'member@example.test']);

        foreach (range(1, 4) as $attempt) {
            $this->post('/login', ['email' => 'member@example.test', 'password' => 'wrong-password']);
        }

        $this->assertFalse($user->fresh()->isLockedOut());
    }

    public function test_session_length_follows_the_setting(): void
    {
        $this->settings(['security.session_lifetime_minutes' => 45]);

        $this->get('/');
        $this->assertSame(45, config('session.lifetime'));
    }

    public function test_an_account_with_two_factor_on_signs_in_only_after_the_code(): void
    {
        $user = $this->staff('owner');

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect(route('two-factor.login'));
        $this->assertGuest();

        $this->post(route('two-factor.login.store'), ['code' => '000000'])->assertSessionHasErrors('code');
        $this->assertGuest();

        $this->post(route('two-factor.login.store'), ['code' => $this->currentStaffCode()]);
        $this->assertAuthenticatedAs($user);

        // The code step counts for administration too.
        $this->get(route('admin.dashboard'))->assertOk();
    }

    public function test_members_turn_two_factor_on_from_their_account_when_allowed(): void
    {
        $member = User::factory()->create();

        $this->actingAs($member)->get(route('account.security'))->assertSee(route('two-factor.setup'), false);
        $this->actingAs($member)->get(route('two-factor.setup'))->assertOk();

        $this->settings(['security.member_two_factor' => false]);
        $this->actingAs($member)->get(route('two-factor.setup'))->assertNotFound();
    }

    public function test_administration_can_stop_requiring_two_factor(): void
    {
        $staff = $this->staff('owner', ['two_factor_secret' => null]);
        $staff->forceFill(['two_factor_secret' => null, 'two_factor_confirmed_at' => null])->save();

        $this->actingAs($staff)->get(route('admin.dashboard'))->assertRedirect(route('admin.mfa.setup'));

        $this->settings(['security.admin_two_factor_required' => false]);
        $this->actingAs($staff)->get(route('admin.dashboard'))->assertOk();
    }

    public function test_staff_cannot_turn_two_factor_off_while_administration_requires_it(): void
    {
        $staff = $this->staff('owner');

        $this->actingAsStaff($staff)->delete(route('two-factor.destroy'), ['password' => 'password'])->assertSessionHasErrorsIn('twoFactor', 'password');
        $this->assertTrue($staff->fresh()->hasTwoFactorEnabled());
    }

    public function test_recovery_codes_are_refused_when_switched_off(): void
    {
        $member = User::factory()->create();
        $codes = app(TwoFactorService::class)->confirm($member, $secret = 'JBSWY3DPEHPK3PXP', (new Totp)->codeAt('JBSWY3DPEHPK3PXP', (new Totp)->timeStep()));
        $this->assertNotEmpty($codes);

        $this->settings(['security.recovery_codes' => false]);
        $this->assertFalse(app(TwoFactorService::class)->verify($member->fresh(), $codes[0]));
    }
}
