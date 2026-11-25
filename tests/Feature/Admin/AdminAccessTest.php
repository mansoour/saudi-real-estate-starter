<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ActsAsStaff;
use Tests\TestCase;

class AdminAccessTest extends TestCase
{
    use ActsAsStaff, RefreshDatabase;

    public function test_guests_are_sent_to_sign_in(): void
    {
        $this->get('/admin')->assertRedirect('/login');
    }

    public function test_applicants_without_the_permission_are_refused(): void
    {
        $this->actingAs(User::factory()->create())->get('/admin')->assertForbidden();
    }

    public function test_unverified_staff_must_verify_first(): void
    {
        $user = $this->staff(attributes: ['email_verified_at' => null]);

        $this->actingAs($user)->get('/admin')->assertRedirect(route('verification.notice'));
    }

    public function test_each_staff_role_reaches_the_overview_after_two_factor_in_both_languages(): void
    {
        foreach (['owner', 'content_editor', 'support', 'billing', 'translator'] as $role) {
            $user = $this->staff($role);

            $this->actingAsStaff($user)->get('/admin')->assertOk()->assertSee(__('admin.dashboard.title', [], 'en'));
        }

        $this->withSession(['locale' => 'ar'])->get('/admin')
            ->assertOk()
            ->assertSee('dir="rtl"', false)
            ->assertSee(__('admin.dashboard.title', [], 'ar'));
    }
}
