<?php

namespace Tests\Feature;

use App\Models\User;
use App\Settings\SettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Js;
use Tests\Concerns\ActsAsStaff;
use Tests\TestCase;

class MaintenanceAndThemeTest extends TestCase
{
    use ActsAsStaff, RefreshDatabase;

    /**
     * @param  array<string, mixed>  $values
     */
    private function settings(array $values): void
    {
        app(SettingsService::class)->update($values, User::factory()->create());
    }

    public function test_maintenance_closes_the_site_to_visitors_and_members_in_their_language(): void
    {
        $this->settings(['maintenance.enabled' => true, 'maintenance.message' => ['en' => 'Fixture: back at noon.', 'ar' => 'تجريبي: نعود ظهرًا.']]);

        // Signing in stays open, so staff can get in.
        $this->get('/login')->assertOk();

        $this->get('/')->assertStatus(503)->assertSee('Fixture: back at noon.');
        $this->withSession(['locale' => 'ar'])->get('/pricing')->assertStatus(503)->assertSee('تجريبي: نعود ظهرًا.');
        $this->actingAs(User::factory()->create())->get('/app')->assertStatus(503);
        $this->getJson('/api/v1/catalogs/en')->assertStatus(503)->assertJsonPath('error.code', 'maintenance');
    }

    public function test_staff_keep_using_the_site_during_maintenance_and_see_a_reminder(): void
    {
        $this->settings(['maintenance.enabled' => true]);
        $staff = $this->staff('owner');

        $this->actingAsStaff($staff)->get('/')->assertOk()->assertSee('data-test="maintenance-banner"', false);
        $this->actingAsStaff($staff)->get(route('admin.dashboard'))->assertOk();
    }

    public function test_without_a_message_the_default_text_is_shown(): void
    {
        $this->settings(['maintenance.enabled' => true]);

        $this->get('/')->assertStatus(503)->assertSee(__('ui.maintenance.text'));
    }

    public function test_the_theme_switch_appears_only_when_dark_mode_is_offered(): void
    {
        $this->get('/')->assertDontSee('data-test="theme-switcher"', false)->assertSee(Js::from(['switchable' => false, 'default' => 'light']), false);

        $this->settings(['appearance.dark_mode' => true, 'appearance.default_theme' => 'system']);

        $this->get('/')->assertSee('data-test="theme-switcher"', false)->assertSee(Js::from(['switchable' => true, 'default' => 'system']), false);
    }
}
