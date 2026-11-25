<?php

namespace Tests\Feature\Admin;

use App\Extension\ExtensionPairingService;
use App\Models\User;
use App\Settings\SettingsService;
use App\Support\AdminBadges;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Spatie\Permission\Models\Role;
use Tests\Concerns\ActsAsStaff;
use Tests\TestCase;

class AdminSectionsTest extends TestCase
{
    use ActsAsStaff, RefreshDatabase;

    public function test_a_section_shows_as_one_sidebar_entry_with_its_pages_as_tabs(): void
    {
        $owner = $this->staff('owner');

        // Marketing: discounts, partners, tracked links and the newsletter together.
        $this->actingAsStaff($owner)->get(route('admin.newsletter.index'))
            ->assertOk()
            ->assertSee('data-test="section-tabs"', false)
            ->assertSee(route('admin.promo-codes.index'))
            ->assertSee(route('admin.partners.index'))
            ->assertSee(route('admin.campaign-links.index'));

        // The people: members, roles and the alerts each role gets.
        $this->actingAsStaff($owner)->get(route('admin.members.index'))
            ->assertOk()
            ->assertSee(route('admin.roles.index'))
            ->assertSee(route('admin.staff-alerts.index'));

        // Insights: visits, who is on now, where sign-ups come from and AI costs.
        $this->actingAsStaff($owner)->get(route('admin.ai-costs.index'))
            ->assertOk()
            ->assertSee(__('admin.sections.insights'))
            ->assertSee(route('admin.visits.index'))
            ->assertSee(route('admin.live.index'))
            ->assertSee(route('admin.referrals.index'));
    }

    public function test_file_storage_is_set_in_integrations_beside_its_keys(): void
    {
        $owner = $this->staff('owner');

        $this->actingAsStaff($owner)->get(route('admin.settings.edit'))->assertOk()->assertDontSee('data-test="settings-storage"', false);
        $this->actingAsStaff($owner)->get(route('admin.integrations.index'))->assertOk()->assertSee('data-test="storage-settings"', false);

        $this->actingAsStaff($owner)->put(route('admin.settings.update'), ['back' => 'integrations', 'settings' => ['storage_r2_bucket' => 'fixture-bucket']])
            ->assertRedirect(route('admin.integrations.index').'#integrations-storage')->assertSessionHas('status', 'storage-settings-saved');
        $this->assertSame('fixture-bucket', app(SettingsService::class)->get('storage.r2_bucket'));
    }

    public function test_tabs_show_only_the_pages_the_staff_member_may_open(): void
    {
        Role::findOrCreate('extension_viewer', 'web')->givePermissionTo(['admin.access', 'users.activity']);
        $viewer = $this->staff('extension_viewer');

        $this->actingAsStaff($viewer)->get(route('admin.extension.index'))
            ->assertOk()
            ->assertSee(route('admin.extension.removals'))
            ->assertDontSee(route('admin.extension.settings'));
        $this->actingAsStaff($viewer)->get(route('admin.extension.settings'))->assertForbidden();
    }

    public function test_the_extension_settings_are_saved_from_the_extension_pages(): void
    {
        $owner = $this->staff('owner');

        $this->actingAsStaff($owner)->get(route('admin.settings.edit'))
            ->assertOk()
            ->assertDontSee('data-test="settings-extension"', false);
        $this->actingAsStaff($owner)->get(route('admin.extension.settings'))
            ->assertOk()
            ->assertSee('data-test="extension-settings"', false);

        $this->actingAsStaff($owner)->put(route('admin.settings.update'), ['back' => 'extension', 'settings' => ['extension_latest_version' => '2.3.0']])
            ->assertRedirect(route('admin.extension.settings'));

        $this->assertSame('2.3.0', app(SettingsService::class)->get('extension.latest_version'));
    }

    public function test_the_extension_count_stays_cleared_after_the_cache_is_emptied(): void
    {
        $owner = $this->staff('owner');
        User::factory()->create()->createToken(ExtensionPairingService::TOKEN_NAME);
        $this->assertSame(['admin.extension.index' => 1], AdminBadges::tabs($owner));

        $this->travel(1)->minutes();
        $this->actingAsStaff($owner)->get(route('admin.extension.index'))->assertOk();
        $this->assertSame([], AdminBadges::tabs($owner->fresh()));

        // Every deploy and "Clear cache" empty the cache: the count does not come back.
        Cache::flush();
        $this->assertSame([], AdminBadges::tabs($owner->fresh()));
    }
}
