<?php

namespace Tests\Feature\Api;

use App\Models\Feature;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * The example metered feature: a task list whose size the plan limits.
 */
class TaskApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_members_add_finish_rename_and_delete_their_tasks(): void
    {
        Feature::query()->where('code', 'tasks')->update(['allowance' => 20]);
        Sanctum::actingAs($member = User::factory()->create());

        $this->postJson('/api/v1/tasks', ['title' => '  Fixture task  '])->assertCreated()
            ->assertJsonPath('data.0.title', 'Fixture task')->assertJsonPath('data.0.done', false)
            ->assertJsonPath('meta.limit', 20)->assertJsonPath('meta.remaining', 19);
        $task = Task::query()->sole();

        $this->patchJson("/api/v1/tasks/{$task->id}", ['done' => true])->assertOk()->assertJsonPath('data.0.done', true);
        $this->patchJson("/api/v1/tasks/{$task->id}", ['title' => 'Renamed fixture task'])->assertOk()->assertJsonPath('data.0.title', 'Renamed fixture task');
        $this->getJson('/api/v1/tasks')->assertOk()->assertJsonCount(1, 'data');

        $this->deleteJson("/api/v1/tasks/{$task->id}")->assertNoContent();
        $this->assertSame(0, Task::query()->where('user_id', $member->id)->count());
    }

    public function test_the_allowance_limits_how_many_tasks_a_member_keeps(): void
    {
        Feature::query()->where('code', 'tasks')->update(['allowance' => 1]);
        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/v1/tasks', ['title' => 'First fixture task'])->assertCreated();
        $this->postJson('/api/v1/tasks', ['title' => 'Second fixture task'])->assertForbidden()
            ->assertJsonPath('error.code', 'limit_reached')->assertJsonPath('error.params.limit', 1);

        // Deleting one makes room again.
        $this->deleteJson('/api/v1/tasks/'.Task::query()->value('id'))->assertNoContent();
        $this->postJson('/api/v1/tasks', ['title' => 'Second fixture task'])->assertCreated();
    }

    public function test_titles_are_validated_with_stable_codes(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/v1/tasks', ['title' => ''])->assertUnprocessable()->assertJsonPath('error.fields.title.0.code', 'required');
        $this->postJson('/api/v1/tasks', ['title' => str_repeat('x', 201)])->assertUnprocessable()->assertJsonPath('error.fields.title.0.code', 'max');
    }

    public function test_nobody_reads_or_changes_someone_elses_tasks(): void
    {
        $task = Task::factory()->for(User::factory()->create())->create();
        Sanctum::actingAs(User::factory()->create());

        $this->patchJson("/api/v1/tasks/{$task->id}", ['done' => true])->assertNotFound();
        $this->deleteJson("/api/v1/tasks/{$task->id}")->assertNotFound();
        $this->getJson('/api/v1/tasks')->assertOk()->assertJsonCount(0, 'data');
        $this->assertNull($task->fresh()->completed_at);
    }

    public function test_guests_and_unverified_members_cannot_use_tasks(): void
    {
        $this->getJson('/api/v1/tasks')->assertUnauthorized();

        Sanctum::actingAs(User::factory()->unverified()->create());
        $this->getJson('/api/v1/tasks')->assertForbidden()->assertJsonPath('error.code', 'email_unverified');
    }
}
