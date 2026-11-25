<?php

namespace Tests\Feature\Admin;

use App\Settings\SettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ActsAsStaff;
use Tests\TestCase;

class SettingsTest extends TestCase
{
    use ActsAsStaff, RefreshDatabase;

    public function test_defaults_apply_until_changed(): void
    {
        $settings = app(SettingsService::class);

        $this->assertSame('gemini-flash-latest', $settings->get('ai.model'));
        $this->assertSame(10, $settings->get('uploads.max_file_mb'));
    }

    public function test_the_owner_updates_settings_and_the_change_is_audited(): void
    {
        $owner = $this->staff('owner');

        $this->actingAsStaff($owner)->get(route('admin.settings.edit'))->assertOk()->assertSee(__('admin.settings.fields.ai_model.label'));

        $this->actingAsStaff($owner)->put(route('admin.settings.update'), ['settings' => [
            'ai_model' => 'gemini-model-x',
            'support_email' => 'support@example.test',
            'uploads_max_file_mb' => '25',
        ]])->assertRedirect(route('admin.settings.edit'))->assertSessionHas('status', 'settings-saved');

        $settings = app(SettingsService::class);
        $this->assertSame('gemini-model-x', $settings->get('ai.model'));
        $this->assertSame('support@example.test', $settings->get('support.email'));
        $this->assertSame(25, $settings->get('uploads.max_file_mb'));

        $this->assertDatabaseHas('audit_logs', ['action' => 'settings.updated', 'actor_id' => $owner->id]);
    }

    public function test_resetting_to_the_default_removes_the_stored_row(): void
    {
        $owner = $this->staff('owner');

        $this->actingAsStaff($owner)->put(route('admin.settings.update'), ['settings' => ['uploads_max_file_mb' => '25']]);
        $this->assertDatabaseHas('settings', ['key' => 'uploads.max_file_mb']);

        $this->actingAsStaff($owner)->put(route('admin.settings.update'), ['settings' => ['uploads_max_file_mb' => '10']]);
        $this->assertDatabaseMissing('settings', ['key' => 'uploads.max_file_mb']);
        $this->assertSame(10, app(SettingsService::class)->get('uploads.max_file_mb'));
    }

    public function test_values_are_validated_by_their_definitions(): void
    {
        $owner = $this->staff('owner');

        $this->actingAsStaff($owner)->put(route('admin.settings.update'), ['settings' => [
            'support_email' => 'not-an-email',
            'uploads_max_file_mb' => '500',
            'ai_model' => 'spaces are not allowed',
        ]])->assertSessionHasErrors(['settings.support_email', 'settings.uploads_max_file_mb', 'settings.ai_model']);

        $this->assertDatabaseCount('settings', 0);
    }

    public function test_unknown_keys_are_ignored(): void
    {
        $owner = $this->staff('owner');

        $this->actingAsStaff($owner)->put(route('admin.settings.update'), ['settings' => ['app_debug' => '1', 'ai_model' => 'm1']]);

        $this->assertDatabaseMissing('settings', ['key' => 'app_debug']);
        $this->assertDatabaseMissing('settings', ['key' => 'app.debug']);
    }

    public function test_staff_without_settings_manage_are_refused(): void
    {
        $translator = $this->staff('translator');

        $this->actingAsStaff($translator)->get(route('admin.settings.edit'))->assertForbidden();
        $this->actingAsStaff($translator)->put(route('admin.settings.update'), ['settings' => ['ai_model' => 'x']])->assertForbidden();
    }
}
