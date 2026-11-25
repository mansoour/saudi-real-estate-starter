<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DataExportAndDeletionTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create(['password' => 'Correct-Horse-9']);
        Sanctum::actingAs($this->user);

        // Fictional data across every member-owned area.
        $this->putJson('/api/v1/onboarding/steps/goal', ['revision' => $this->getJson('/api/v1/onboarding')->json('data.revision'), 'goal' => 'organize']);
        $this->postJson('/api/v1/tasks', ['title' => 'Fixture task'])->assertCreated();
        $this->user->createToken('fixture-extension');
    }

    public function test_the_export_contains_the_members_data_and_no_secrets(): void
    {
        $response = $this->actingAs($this->user)->get(route('account.export'))->assertOk();
        $json = $response->streamedContent();
        $data = json_decode($json, true);

        $this->assertSame('saas-export-v1', $data['format']);
        $this->assertSame($this->user->email, $data['account']['email']);
        $this->assertSame('organize', $data['onboarding']['answers']['goal']);
        $this->assertSame('Fixture task', $data['tasks'][0]['title']);
        $this->assertFalse($data['tasks'][0]['done']);

        foreach (['password', 'remember_token', 'two_factor_secret', 'fixture-extension', 'user_id'] as $secret) {
            $this->assertStringNotContainsString($secret, $json);
        }
        $this->assertDatabaseHas('audit_logs', ['action' => 'account.exported']);
    }

    public function test_the_data_and_privacy_page_offers_the_export(): void
    {
        $this->actingAs($this->user)->get(route('account.privacy'))->assertOk()->assertSee('data-test="export-link"', false);
    }

    public function test_deleting_the_account_removes_everything_including_tokens(): void
    {
        // The fixtures used Sanctum's guard; account deletion is a browser (web guard) action.
        $this->app['auth']->shouldUse('web');
        $this->actingAs($this->user, 'web')->delete('/account', ['password' => 'Correct-Horse-9'])->assertRedirect('/');

        foreach (['users', 'onboarding_states', 'tasks', 'personal_access_tokens'] as $table) {
            $this->assertSame(0, DB::table($table)->count(), "{$table} should be empty");
        }
    }
}
