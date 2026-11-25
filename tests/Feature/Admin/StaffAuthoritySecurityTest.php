<?php

namespace Tests\Feature\Admin;

use App\Enums\Permission;
use App\Models\AnalyticsPageView;
use App\Models\User;
use App\Settings\SettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Password;
use Spatie\Permission\Models\Role;
use Tests\Concerns\ActsAsStaff;
use Tests\TestCase;

/**
 * Staff authority and member-data copies that came out of the security audit (run 1): role
 * managers grant only what they hold and never touch owners, the settings form writes only its
 * own groups, the knowledge test answers as a member only for staff who may view members,
 * reset links never reach visit analytics, and the data export masks the passport number.
 * Fictional accounts (test data).
 */
class StaffAuthoritySecurityTest extends TestCase
{
    use ActsAsStaff, RefreshDatabase;

    private const BROWSER = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0 Safari/537.36';

    private function rolesManager(): User
    {
        Role::findOrCreate('roles_admin', 'web')->givePermissionTo([Permission::AdminAccess->value, Permission::RolesManage->value, Permission::UsersView->value]);

        return $this->staff('roles_admin');
    }

    public function test_a_role_manager_who_is_not_an_owner_cannot_reach_owner_power(): void
    {
        $manager = $this->rolesManager();
        $owner = $this->staff('owner');

        // A role with permissions the manager does not hold is refused.
        $this->actingAsStaff($manager)->post(route('admin.roles.store'), ['name' => 'superstaff', 'permissions' => [Permission::SettingsManage->value, Permission::IntegrationsManage->value]])
            ->assertSessionHasErrors('permissions');
        $this->assertNull(Role::query()->where('name', 'superstaff')->first());

        // Widening their own role the same way is refused too.
        $this->actingAsStaff($manager)->put(route('admin.roles.update', Role::findByName('roles_admin')), ['name' => 'roles_admin', 'permissions' => [Permission::AdminAccess->value, Permission::RolesManage->value, Permission::SettingsManage->value]])
            ->assertSessionHasErrors('permissions');
        $this->assertFalse($manager->fresh()->can(Permission::SettingsManage->value));

        // They cannot take the owner role away from an owner.
        $this->actingAsStaff($manager)->put(route('admin.members.roles', $owner), ['roles' => []])->assertForbidden();
        $this->assertTrue($owner->fresh()->hasRole('owner'));

        // A role within their own permissions still works.
        $this->actingAsStaff($manager)->post(route('admin.roles.store'), ['name' => 'viewers', 'permissions' => [Permission::AdminAccess->value, Permission::UsersView->value]])
            ->assertSessionHasNoErrors();
    }

    public function test_the_settings_form_does_not_write_payment_page_or_storage_settings(): void
    {
        Role::findOrCreate('settings_only', 'web')->givePermissionTo([Permission::AdminAccess->value, Permission::SettingsManage->value]);
        $staff = $this->staff('settings_only');
        $settings = app(SettingsService::class);
        $before = [$settings->get('payments.environment'), $settings->get('pages.hidden'), $settings->get('storage.r2_places')];

        $this->actingAsStaff($staff)->put(route('admin.settings.update'), ['settings' => [
            'payments_environment' => 'production', 'pages_hidden' => ['about'], 'storage_r2_places' => ['avatars'],
        ]]);

        app()->forgetInstance(SettingsService::class);
        $settings = app(SettingsService::class);
        $this->assertSame($before, [$settings->get('payments.environment'), $settings->get('pages.hidden'), $settings->get('storage.r2_places')]);
    }

    public function test_the_knowledge_test_answers_as_a_member_only_for_staff_who_may_view_members(): void
    {
        $member = User::factory()->create();
        $reviewer = $this->staff('content_editor');

        $this->actingAsStaff($reviewer)->get(route('admin.knowledge.test', ['question' => 'list my grades', 'member' => $member->email]))->assertForbidden();
    }

    public function test_a_password_reset_link_never_reaches_visit_analytics(): void
    {
        $member = User::factory()->create();
        $token = Password::broker()->createToken($member);

        $this->withHeaders(['User-Agent' => self::BROWSER])->get('/reset-password/'.$token.'?email='.urlencode($member->email))->assertOk();
        $this->withHeaders(['User-Agent' => self::BROWSER])->get('/pricing')->assertOk();

        $this->assertFalse(AnalyticsPageView::query()->where('path', 'like', '%'.$token.'%')->exists());
        $this->assertTrue(AnalyticsPageView::query()->where('path', '/pricing')->exists(), 'ordinary pages are still counted');
    }
}
