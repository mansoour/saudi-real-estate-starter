<?php

namespace Tests\Feature\Api;

use App\Extension\ExtensionPairingService;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExtensionApiTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create(['name' => 'Fixture Applicant']);
    }

    /**
     * Pairs an extension through the real flow and returns its token.
     */
    private function pairedToken(?User $user = null): string
    {
        $pairing = $this->postJson('/api/v1/extension/pairings', ['extension_version' => '0.1.0'])->json('data');
        $this->actingAs($user ?? $this->user)->postJson('/api/v1/extension/pairings/approve', ['user_code' => $pairing['user_code'], 'confirmed' => true])->assertOk();
        $this->app['auth']->forgetGuards();

        return $this->postJson("/api/v1/extension/pairings/{$pairing['pairing_id']}/token", ['secret' => $pairing['secret']])->json('data.token');
    }

    private function asExtension(string $token): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($token);
    }

    public function test_a_browser_session_cannot_use_extension_endpoints(): void
    {
        $this->actingAs($this->user)->getJson('/api/v1/extension/home')->assertForbidden()->assertJsonPath('error.code', 'token_scope');
    }

    public function test_connected_devices_lists_and_revokes_extensions(): void
    {
        $token = $this->pairedToken();
        $this->user->createToken('other-client');

        $devices = $this->actingAs($this->user)->getJson('/api/v1/devices')->assertOk()->json('data');
        $this->assertCount(1, $devices);
        $this->assertSame('0.1.0', $devices[0]['extension_version']);

        // Someone else cannot revoke it.
        $this->actingAs(User::factory()->create())->deleteJson("/api/v1/devices/{$devices[0]['id']}")->assertNotFound();

        $this->actingAs($this->user)->deleteJson("/api/v1/devices/{$devices[0]['id']}")->assertNoContent();
        $this->assertDatabaseHas('audit_logs', ['action' => 'extension.disconnected', 'actor_id' => $this->user->id]);
        $this->asExtension($token)->getJson('/api/v1/extension/session')->assertUnauthorized();
    }

    public function test_the_extension_can_sign_itself_out(): void
    {
        $token = $this->pairedToken();

        $this->asExtension($token)->deleteJson('/api/v1/extension/session')->assertNoContent();
        $this->asExtension($token)->getJson('/api/v1/extension/session')->assertUnauthorized();
    }

    public function test_tokens_expire(): void
    {
        $token = $this->pairedToken();
        $this->travel(ExtensionPairingService::TOKEN_DAYS + 1)->days();

        $this->asExtension($token)->getJson('/api/v1/extension/session')->assertUnauthorized();
    }

    public function test_deleting_the_account_removes_pairings_and_tokens(): void
    {
        $this->pairedToken();

        $this->user->delete();

        $this->assertDatabaseCount('extension_pairings', 0);
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }
}
