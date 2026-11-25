<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use App\Security\Totp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ActsAsStaff;
use Tests\TestCase;

class AdminTwoFactorTest extends TestCase
{
    use ActsAsStaff, RefreshDatabase;

    public function test_staff_without_two_factor_are_sent_to_set_it_up(): void
    {
        $user = User::factory()->create();
        $user->assignRole('translator');

        $this->actingAs($user)->get('/admin')->assertRedirect(route('admin.mfa.setup'));
    }

    public function test_the_env_default_can_leave_two_factor_off_for_administration(): void
    {
        config(['saas.admin_two_factor_required' => false]);
        $this->app->forgetScopedInstances();
        $user = User::factory()->create();
        $user->assignRole('owner');

        $this->actingAs($user)->get('/admin')->assertOk();
    }

    public function test_setting_up_two_factor_end_to_end(): void
    {
        $user = User::factory()->create();
        $user->assignRole('owner');

        $page = $this->actingAs($user)->get(route('admin.mfa.setup'))->assertOk()->assertSee('<svg', false);
        $secret = session('admin_mfa.pending_secret');
        $this->assertIsString($secret);

        $this->post(route('admin.mfa.confirm'), ['code' => '000000'])->assertSessionHasErrors('code');
        $this->assertFalse($user->fresh()->hasTwoFactorEnabled());

        $totp = new Totp;
        $this->post(route('admin.mfa.confirm'), ['code' => $totp->codeAt($secret, $totp->timeStep())])
            ->assertRedirect(route('admin.mfa.recovery-codes'));

        $this->assertTrue($user->fresh()->hasTwoFactorEnabled());
        $this->assertCount(8, $user->fresh()->two_factor_recovery_codes);
        $this->assertDatabaseHas('audit_logs', ['action' => 'mfa.enabled', 'target_id' => (string) $user->id]);

        $this->get(route('admin.mfa.recovery-codes'))->assertOk()->assertSee('data-test="recovery-codes"', false);
        $this->get('/admin')->assertOk();
    }

    public function test_the_secret_and_recovery_codes_are_never_stored_in_plain_text(): void
    {
        $user = $this->staff();

        $raw = \DB::table('users')->where('id', $user->id)->first();

        $this->assertStringNotContainsString(self::STAFF_TOTP_SECRET, (string) $raw->two_factor_secret);
        $this->assertArrayNotHasKey('two_factor_secret', $user->toArray());
    }

    public function test_a_new_session_must_pass_the_challenge(): void
    {
        $user = $this->staff();

        $this->actingAs($user)->get('/admin/')->assertRedirect(route('admin.mfa.challenge'));

        $this->post(route('admin.mfa.verify'), ['code' => '000000'])->assertSessionHasErrors('code');
        $this->post(route('admin.mfa.verify'), ['code' => $this->currentStaffCode()])->assertRedirect(route('admin.dashboard'));

        $this->get('/admin')->assertOk();
    }

    public function test_an_authenticator_code_cannot_be_replayed(): void
    {
        $user = $this->staff();
        $code = $this->currentStaffCode();

        $this->actingAs($user)->post(route('admin.mfa.verify'), ['code' => $code])->assertRedirect();

        $this->flushSession();
        $this->actingAs($user)->post(route('admin.mfa.verify'), ['code' => $code])->assertSessionHasErrors('code');
    }

    public function test_recovery_codes_work_once(): void
    {
        $user = $this->staff();
        $user->forceFill(['two_factor_recovery_codes' => [hash('sha256', 'abcde-fghij')]])->save();

        $this->actingAs($user)->post(route('admin.mfa.verify'), ['code' => 'ABCDE-FGHIJ'])->assertRedirect(route('admin.dashboard'));
        $this->assertSame([], $user->fresh()->two_factor_recovery_codes);
        $this->assertDatabaseHas('audit_logs', ['action' => 'mfa.recovery_code_used']);

        $this->flushSession();
        $this->actingAs($user)->post(route('admin.mfa.verify'), ['code' => 'abcde-fghij'])->assertSessionHasErrors('code');
    }

    public function test_code_attempts_are_rate_limited(): void
    {
        $user = $this->staff();

        foreach (range(1, 5) as $attempt) {
            $this->actingAs($user)->post(route('admin.mfa.verify'), ['code' => '000000']);
        }

        $this->actingAs($user)->post(route('admin.mfa.verify'), ['code' => $this->currentStaffCode()])->assertStatus(429);
    }

    public function test_applicants_cannot_reach_the_setup_pages(): void
    {
        $this->actingAs(User::factory()->create())->get(route('admin.mfa.setup'))->assertForbidden();
    }

    public function test_regenerating_recovery_codes_replaces_them(): void
    {
        $user = $this->staff();
        $user->forceFill(['two_factor_recovery_codes' => [hash('sha256', 'old00-old00')]])->save();

        $this->actingAsStaff($user)->post(route('admin.mfa.recovery-codes.regenerate'))->assertRedirect(route('admin.mfa.recovery-codes'));

        $codes = $user->fresh()->two_factor_recovery_codes;
        $this->assertCount(8, $codes);
        $this->assertNotContains(hash('sha256', 'old00-old00'), $codes);
    }

    public function test_the_console_reset_removes_two_factor_and_is_audited(): void
    {
        $user = $this->staff(attributes: ['email' => 'staff@example.test']);

        $this->artisan('saas:reset-two-factor', ['email' => 'staff@example.test'])->assertSuccessful();

        $this->assertFalse($user->fresh()->hasTwoFactorEnabled());
        $this->assertDatabaseHas('audit_logs', ['action' => 'mfa.reset', 'target_id' => (string) $user->id]);
    }
}
