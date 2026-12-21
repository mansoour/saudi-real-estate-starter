<?php

namespace Tests\Feature;

use App\Models\Feature;
use App\Models\Plan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\ActsAsStaff;
use Tests\TestCase;

class FeatureSwitchesTest extends TestCase
{
    use ActsAsStaff, RefreshDatabase;

    private function feature(string $code): Feature
    {
        return Feature::query()->where('code', $code)->sole();
    }

    private function freePlan(): Plan
    {
        return Plan::query()->where('code', 'free')->sole();
    }

    public function test_staff_switch_a_feature_off_for_everyone_and_the_app_hides_it(): void
    {
        $owner = $this->staff();
        $this->actingAsStaff($owner)->get(route('admin.plans.index'))->assertOk()->assertSee('data-test="feature-switch-tasks"', false);

        $this->actingAsStaff($owner)->patch(route('admin.features.switch', $this->feature('tasks')), ['is_enabled' => 0])
            ->assertRedirect(route('admin.plans.index'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'features.switched_off']);

        auth()->logout();
        Sanctum::actingAs(User::factory()->create());
        $this->getJson('/api/v1/tasks')->assertForbidden()->assertJsonPath('error.code', 'feature_unavailable');
        $this->getJson('/api/v1/me')->assertJsonPath('data.features.tasks', false)->assertJsonPath('data.features.ai_basic', true);
    }

    public function test_core_features_cannot_be_switched_off_and_checked_features_cannot_be_deleted(): void
    {
        $owner = $this->staff();

        $this->actingAsStaff($owner)->patch(route('admin.features.switch', $this->feature('export')), ['is_enabled' => 0])->assertStatus(422);
        $this->actingAsStaff($owner)->delete(route('admin.features.destroy', $this->feature('tasks')))->assertSessionHas('status', 'feature-in-use');
        $this->actingAsStaff($owner)->put(route('admin.features.update', $this->feature('tasks')), ['code' => 'renamed', 'name' => ['en' => 'Tracking']])
            ->assertSessionHasErrors('code');

        $this->assertTrue($this->feature('export')->is_enabled);
        $this->assertDatabaseHas('features', ['code' => 'tasks']);
    }

    public function test_a_task_allowance_set_by_staff_limits_entries(): void
    {
        $this->freePlan()->features()->updateExistingPivot($this->feature('tasks')->id, ['allowance' => 1]);
        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/v1/tasks', ['title' => 'Fixture task'])->assertCreated();
        $this->postJson('/api/v1/tasks', ['title' => 'Fixture second task'])
            ->assertForbidden()->assertJsonPath('error.code', 'plan_limit_reached')->assertJsonPath('error.params.limit', 1);
    }
}
