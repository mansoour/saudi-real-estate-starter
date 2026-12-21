<?php

namespace Tests\Feature;

use App\Notifications\MemberNotification;
use App\Notifications\NotificationCatalog;
use App\Notifications\StaffAlertSettings;
use App\Operations\HealthReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\ActsAsStaff;
use Tests\TestCase;

class StaffAlertsTest extends TestCase
{
    use ActsAsStaff, RefreshDatabase;

    /**
     * Every staff alert as the admin form sends it, with one changed.
     *
     * @param  array<string, array<string, mixed>>  $changes
     * @return array<string, array<string, mixed>>
     */
    private function form(array $changes): array
    {
        $alerts = [];
        foreach (app(StaffAlertSettings::class)->all() as $type => $setting) {
            $alerts[$type] = ['enabled' => (int) $setting['enabled'], 'roles' => $setting['roles'], 'in_app' => (int) $setting['in_app'], 'email' => (int) $setting['email'], ...($changes[$type] ?? [])];
        }

        return ['alerts' => $alerts];
    }

    public function test_admins_choose_which_roles_get_each_alert_and_how(): void
    {
        Notification::fake();
        $owner = $this->staff();
        $support = $this->staff('support');

        $this->actingAsStaff($owner)->get(route('admin.staff-alerts.index'))->assertOk()->assertSee('data-test="staff-alert-staff_new_member"', false);
        $this->actingAsStaff($owner)->put(route('admin.staff-alerts.update'), $this->form([
            'staff_new_member' => ['roles' => ['support'], 'in_app' => 1, 'email' => 1],
        ]))->assertRedirect(route('admin.staff-alerts.index'));

        $this->post('/logout');
        $this->post('/register', ['phone' => '0500000000', 'name' => 'Fixture Newcomer', 'email' => 'newcomer@example.test', 'password' => 'Fixture-Pass-123!', 'password_confirmation' => 'Fixture-Pass-123!', 'terms' => 1]);

        Notification::assertSentTo($support, MemberNotification::class, fn ($n) => $n->type === 'staff_new_member');
        Notification::assertNotSentTo($owner, MemberNotification::class, fn ($n) => $n->type === 'staff_new_member');
        $this->assertTrue(NotificationCatalog::preferences($support)['staff_new_member']['email'], 'the default channel set by the admin');
        $this->assertFalse(NotificationCatalog::receives($owner, 'staff_new_member'));
    }

    public function test_a_switched_off_alert_goes_to_nobody(): void
    {
        Notification::fake();
        $owner = $this->staff();
        $this->actingAsStaff($owner)->put(route('admin.staff-alerts.update'), $this->form(['staff_health_failing' => ['enabled' => 0]]))->assertRedirect();

        $this->mock(HealthReport::class, fn ($mock) => $mock->shouldReceive('failing')->andReturn([['check' => 'queue', 'status' => 'failed', 'message' => 'stuck', 'params' => []]]));
        auth()->logout();
        $this->artisan('saas:send-health-alerts')->assertSuccessful();

        Notification::assertNotSentTo($owner, MemberNotification::class, fn ($n) => $n->type === 'staff_health_failing');
    }

    public function test_failing_health_reaches_staff(): void
    {
        Notification::fake();
        $owner = $this->staff();

        $this->mock(HealthReport::class, fn ($mock) => $mock->shouldReceive('failing')->andReturn([['check' => 'queue', 'status' => 'failed', 'message' => 'stuck', 'params' => []]]));
        // The scheduler checks health with nobody signed in.
        auth()->logout();
        $this->artisan('saas:send-health-alerts')->assertSuccessful();
        Notification::assertSentTo($owner, MemberNotification::class, fn ($n) => $n->type === 'staff_health_failing' && $n->params['checks'] === 'queue');
    }

    public function test_only_staff_who_manage_roles_set_alerts(): void
    {
        $this->actingAsStaff($this->staff('support'))->get(route('admin.staff-alerts.index'))->assertForbidden();
    }
}
