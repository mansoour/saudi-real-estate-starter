<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\Concerns\ActsAsStaff;
use Tests\TestCase;

class MembersAndRolesTest extends TestCase
{
    use ActsAsStaff, RefreshDatabase;

    public function test_members_are_listed_and_filtered_by_role(): void
    {
        $owner = $this->staff('owner', ['name' => 'Fixture Owner']);
        User::factory()->create(['name' => 'Fixture Free Member']);

        $this->actingAsStaff($owner)->get(route('admin.members.index'))->assertOk()->assertSee('Fixture Free Member')->assertSee('Fixture Owner');
        $this->actingAsStaff($owner)->get(route('admin.members.index', ['role' => 'staff']))
            ->assertOk()->assertSee('Fixture Owner')->assertDontSee('Fixture Free Member');
    }

    public function test_regular_members_can_be_listed_apart_from_staff(): void
    {
        $owner = $this->staff('owner');
        $member = User::factory()->create(['email' => 'regular-member@example.test']);

        $this->actingAsStaff($owner)->get(route('admin.members.index', ['role' => 'members']))
            ->assertOk()->assertSee($member->email)->assertDontSee($owner->email);
    }

    public function test_staff_see_how_each_member_signed_up_and_filter_by_it(): void
    {
        $owner = $this->staff('owner');
        $google = User::factory()->create(['email' => 'google-member@example.test']);
        $google->forceFill(['signup_method' => 'google'])->save();
        $emailMember = User::factory()->create(['email' => 'form-member@example.test']);

        $this->actingAsStaff($owner)->get(route('admin.members.index', ['method' => 'google']))->assertOk()
            ->assertSee($google->email)->assertDontSee($emailMember->email)
            ->assertSee(__('admin.members.signup.option', ['method' => 'Google', 'count' => 1]));
        $this->actingAsStaff($owner)->get(route('admin.members.index', ['method' => 'email']))->assertOk()
            ->assertSee($emailMember->email)->assertDontSee($google->email);
        $this->actingAsStaff($owner)->get(route('admin.members.show', $google))->assertOk()
            ->assertSeeInOrder([__('admin.members.signup.label'), 'Google']);
    }

    public function test_staff_create_a_role_with_permissions_and_give_it_to_a_member(): void
    {
        $owner = $this->staff('owner');
        $member = User::factory()->create();

        $this->actingAsStaff($owner)->post(route('admin.roles.store'), ['name' => 'marketing', 'permissions' => ['admin.access', 'blog.manage']])
            ->assertRedirect(route('admin.roles.index'));
        $this->assertEqualsCanonicalizing(['admin.access', 'blog.manage'], Role::findByName('marketing')->permissions->pluck('name')->all());

        $this->actingAsStaff($owner)->put(route('admin.members.roles', $member), ['roles' => ['marketing']])->assertRedirect();
        $this->assertTrue($member->refresh()->can('blog.manage'));

        // A role someone has cannot be deleted; the owner role never.
        $this->actingAsStaff($owner)->delete(route('admin.roles.destroy', Role::findByName('marketing')))->assertSessionHas('status', 'role-in-use');
        $this->actingAsStaff($owner)->put(route('admin.roles.update', Role::findByName('owner')), ['name' => 'owner'])->assertForbidden();
    }

    public function test_nobody_removes_the_owner_role_from_themselves_and_only_owners_make_owners(): void
    {
        $owner = $this->staff('owner');
        $this->actingAsStaff($owner)->put(route('admin.members.roles', $owner), ['roles' => []])->assertSessionHas('status', 'own-owner');
        $this->assertTrue($owner->refresh()->hasRole('owner'));

        Role::findOrCreate('roles_admin', 'web')->givePermissionTo(['admin.access', 'roles.manage', 'users.view']);
        $rolesAdmin = $this->staff('roles_admin');
        $this->actingAsStaff($rolesAdmin)->put(route('admin.members.roles', User::factory()->create()), ['roles' => ['owner']])->assertForbidden();
    }

    public function test_members_need_the_view_permission(): void
    {
        $this->actingAsStaff($this->staff('translator'))->get(route('admin.members.index'))->assertForbidden();
    }

    public function test_each_area_has_its_own_permission(): void
    {
        Role::findOrCreate('settings_only', 'web')->givePermissionTo(['admin.access', 'settings.manage', 'users.view']);
        $staff = $this->staff('settings_only');

        $this->actingAsStaff($staff)->get(route('admin.settings.edit'))->assertOk();
        $this->actingAsStaff($staff)->get(route('admin.members.index'))->assertOk();
        foreach (['admin.integrations.index', 'admin.branding.edit', 'admin.email-templates.index', 'admin.health.index', 'admin.live.index', 'admin.visits.index', 'admin.ai-costs.index', 'admin.faqs.index'] as $route) {
            $this->actingAsStaff($staff)->get(route($route))->assertForbidden();
        }

        Role::findByName('settings_only')->givePermissionTo('integrations.manage');
        $this->actingAsStaff($staff->fresh())->get(route('admin.integrations.index'))->assertOk();
    }

    public function test_the_roles_page_lists_permissions_by_area_with_what_they_allow(): void
    {
        $this->actingAsStaff($this->staff())->get(route('admin.roles.index'))->assertOk()
            ->assertSee('data-test="permission-group-system"', false)
            ->assertSee(__('admin.permission_hints.integrations_manage'));
    }
}
