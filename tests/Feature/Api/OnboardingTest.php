<?php

namespace Tests\Feature\Api;

use App\Models\OnboardingState;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class OnboardingTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->unverified()->create();
        Sanctum::actingAs($this->user);
    }

    private function save(string $step, array $data, ?int $revision = null): TestResponse
    {
        $revision ??= OnboardingState::query()->where('user_id', $this->user->id)->value('revision') ?? 1;

        return $this->putJson("/api/v1/onboarding/steps/{$step}", ['revision' => $revision, ...$data]);
    }

    public function test_a_new_member_starts_at_welcome_and_steps_autosave(): void
    {
        $this->getJson('/api/v1/onboarding')
            ->assertOk()
            ->assertJsonPath('data.current_step', 'welcome')
            ->assertJsonPath('data.completed', false)
            ->assertJsonPath('data.steps', ['welcome', 'goal', 'role', 'team', 'preferences', 'plan']);

        $this->save('goal', ['goal' => 'organize'])
            ->assertOk()
            ->assertJsonPath('data.current_step', 'role')
            ->assertJsonPath('data.revision', 2)
            ->assertJsonPath('data.answers.goal', 'organize');
    }

    public function test_steps_are_validated_with_stable_codes(): void
    {
        $this->getJson('/api/v1/onboarding');

        $this->save('goal', ['goal' => 'invented'])->assertUnprocessable()->assertJsonPath('error.fields.goal.0.code', 'in');
        $this->save('team', ['team_size' => 'enormous'])->assertUnprocessable()->assertJsonPath('error.fields.team_size.0.code', 'in');
        $this->putJson('/api/v1/onboarding/steps/not-a-step', ['revision' => 1])->assertNotFound();
    }

    public function test_only_the_steps_own_answers_are_stored(): void
    {
        $this->getJson('/api/v1/onboarding');

        $this->save('role', ['role' => 'manager', 'password' => 'never-stored', 'national_id' => '1000000000'])->assertOk();

        // Raw column, to prove what is actually stored.
        $answers = DB::table('onboarding_states')->where('user_id', $this->user->id)->value('answers');
        $this->assertSame('manager', json_decode($answers, true)['role']);
        $this->assertStringNotContainsString('never-stored', $answers);
        $this->assertStringNotContainsString('national_id', $answers);
    }

    public function test_a_stale_revision_is_rejected(): void
    {
        $this->getJson('/api/v1/onboarding');
        $this->save('goal', ['goal' => 'organize'], 1)->assertOk();

        $this->save('goal', ['goal' => 'learn'], 1)->assertStatus(409)->assertJsonPath('error.code', 'stale_revision');
    }

    public function test_guest_answers_are_imported_once_and_invalid_answers_are_dropped(): void
    {
        $this->postJson('/api/v1/onboarding/import', ['answers' => [
            'goal' => 'collaborate',
            'team_size' => 'enormous', // invalid: dropped
            'password' => 'never-stored',
        ]])->assertOk()
            ->assertJsonPath('data.answers.goal', 'collaborate')
            ->assertJsonPath('data.current_step', 'role')
            ->assertJsonMissingPath('data.answers.team_size')
            ->assertJsonMissingPath('data.answers.password');

        $this->postJson('/api/v1/onboarding/import', ['answers' => ['goal' => 'learn']])
            ->assertJsonPath('data.answers.goal', 'collaborate');
    }

    public function test_answers_on_the_device_replace_the_saved_ones_only_when_chosen(): void
    {
        $this->getJson('/api/v1/onboarding');
        $this->save('goal', ['goal' => 'organize']);

        $this->postJson('/api/v1/onboarding/import', ['answers' => ['goal' => 'learn']])->assertJsonPath('data.answers.goal', 'organize');
        $this->postJson('/api/v1/onboarding/import', ['answers' => ['goal' => 'learn'], 'replace' => true])->assertJsonPath('data.answers.goal', 'learn');
    }

    public function test_visitors_see_a_suggested_plan_without_anything_being_stored(): void
    {
        $this->app['auth']->forgetGuards();

        $this->postJson('/api/v1/onboarding/preview', ['answers' => ['goal' => 'organize', 'team_size' => 'solo', 'role' => 'nonsense']])
            ->assertOk()
            ->assertJsonPath('data.answers.goal', 'organize')
            ->assertJsonMissingPath('data.answers.role')
            ->assertJsonPath('data.suggested_plan.code', 'free')
            ->assertJsonPath('data.suggested_plan.is_free', true);

        // A team is offered the featured plan.
        $this->postJson('/api/v1/onboarding/preview', ['answers' => ['team_size' => 'small']])->assertJsonPath('data.suggested_plan.code', 'pro');

        $this->assertDatabaseCount('onboarding_states', 0);
        $this->getJson('/api/v1/onboarding')->assertUnauthorized();
    }

    public function test_completing_and_starting_over(): void
    {
        $this->getJson('/api/v1/onboarding');
        $this->save('goal', ['goal' => 'organize']);
        $revision = OnboardingState::query()->where('user_id', $this->user->id)->value('revision');

        $this->postJson('/api/v1/onboarding/complete', ['revision' => $revision])->assertOk()->assertJsonPath('data.completed', true);
        $this->postJson('/api/v1/onboarding/reset')->assertOk()->assertJsonPath('data.completed', false)->assertJsonPath('data.current_step', 'welcome');
    }
}
