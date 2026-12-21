<?php

namespace Tests\Feature;

use App\Models\Feature;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;
use Tests\Concerns\ActsAsStaff;
use Tests\TestCase;

class FeatureSwitchesTest extends TestCase
{
    use ActsAsStaff, RefreshDatabase;

    private function feature(string $code): Feature
    {
        return Feature::query()->where('code', $code)->sole();
    }

    public function test_staff_switch_a_feature_off_for_everyone_and_members_see_it_off(): void
    {
        $owner = $this->staff();
        $this->actingAsStaff($owner)->get(route('admin.features.index'))->assertOk()->assertSee('data-test="feature-ai_basic"', false);

        $this->actingAsStaff($owner)->put(route('admin.features.update', $this->feature('ai_basic')), ['is_enabled' => 0])
            ->assertSessionHas('status', 'feature-saved');
        $this->assertDatabaseHas('audit_logs', ['action' => 'features.updated']);

        auth()->logout();
        Sanctum::actingAs(User::factory()->create());
        $this->getJson('/api/v1/me')->assertJsonPath('data.features.ai_basic', false)->assertJsonPath('data.features.ai_writing', true);
    }

    public function test_core_features_stay_on(): void
    {
        $this->actingAsStaff($this->staff())->put(route('admin.features.update', $this->feature('export')), ['is_enabled' => 0])
            ->assertSessionHas('status', 'feature-saved');

        $this->assertTrue($this->feature('export')->is_enabled);
    }

    public function test_an_allowance_set_by_staff_is_kept_and_an_empty_one_lifts_it(): void
    {
        $owner = $this->staff();
        $this->actingAsStaff($owner)->put(route('admin.features.update', $this->feature('ai_basic')), ['is_enabled' => 1, 'allowance' => 3])->assertSessionHasNoErrors();
        $this->assertSame(3, $this->feature('ai_basic')->allowance);

        $this->actingAsStaff($owner)->put(route('admin.features.update', $this->feature('ai_basic')), ['is_enabled' => 1, 'allowance' => ''])->assertSessionHasNoErrors();
        $this->assertNull($this->feature('ai_basic')->allowance);
    }

    public function test_only_staff_who_manage_features_open_the_page(): void
    {
        Role::findOrCreate('content_only', 'web')->givePermissionTo(['admin.access', 'blog.manage']);

        $this->actingAsStaff($this->staff('content_only'))->get(route('admin.features.index'))->assertForbidden();
        $this->actingAsStaff($this->staff('billing'))->get(route('admin.features.index'))->assertOk();
    }
}
