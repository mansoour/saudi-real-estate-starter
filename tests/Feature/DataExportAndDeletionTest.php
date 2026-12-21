<?php

namespace Tests\Feature;

use App\Models\Property;
use App\Models\PropertyRequest;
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
        $this->user->favoriteProperties()->attach(Property::factory()->create(['title' => ['en' => 'Fixture kept villa']]));
        PropertyRequest::factory()->create(['user_id' => $this->user->id, 'name' => 'Fixture Member']);
        $this->user->createToken('fixture-extension');
    }

    public function test_the_export_contains_the_members_data_and_no_secrets(): void
    {
        $response = $this->actingAs($this->user)->get(route('account.export'))->assertOk();
        $json = $response->streamedContent();
        $data = json_decode($json, true);

        $this->assertSame('saas-export-v1', $data['format']);
        $this->assertSame($this->user->email, $data['account']['email']);
        $this->assertSame('Fixture kept villa', $data['favorite_properties'][0]['title']);
        $this->assertSame('Fixture Member', $data['property_requests'][0]['name']);
        $this->assertArrayNotHasKey('staff_note', $data['property_requests'][0]);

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

        foreach (['users', 'property_favorites', 'personal_access_tokens'] as $table) {
            $this->assertSame(0, DB::table($table)->count(), "{$table} should be empty");
        }
        // The office keeps the request it followed up, no longer linked to an account.
        $this->assertNull(DB::table('property_requests')->value('user_id'));
    }
}
