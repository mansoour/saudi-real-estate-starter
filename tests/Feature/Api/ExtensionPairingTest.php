<?php

namespace Tests\Feature\Api;

use App\Models\ExtensionPairing;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class ExtensionPairingTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array{pairing_id: string, user_code: string, secret: string}
     */
    private function startPairing(): array
    {
        return $this->postJson('/api/v1/extension/pairings', ['extension_version' => '0.1.0', 'platform' => 'Windows'])
            ->assertCreated()
            ->json('data');
    }

    private function poll(array $pairing, ?string $secret = null): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->postJson("/api/v1/extension/pairings/{$pairing['pairing_id']}/token", ['secret' => $secret ?? $pairing['secret']]);
    }

    private function approve(User $user, string $code): TestResponse
    {
        return $this->actingAs($user)->postJson('/api/v1/extension/pairings/approve', ['user_code' => $code, 'confirmed' => true]);
    }

    private function asExtension(string $token): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($token);
    }

    public function test_the_extension_is_paired_by_a_code_the_applicant_approves(): void
    {
        $user = User::factory()->create();
        $pairing = $this->startPairing();

        $this->assertMatchesRegularExpression('/^[A-Z2-9]{4}-[A-Z2-9]{4}$/', $pairing['user_code']);
        $this->assertSame(64, strlen($pairing['secret']));
        $this->poll($pairing)->assertOk()->assertJsonPath('data.status', 'pending');

        // Typed loosely on the website: lower case, no dash.
        $this->approve($user, strtolower(str_replace('-', '', $pairing['user_code'])))->assertOk()->assertJsonPath('data.extension_version', '0.1.0');

        $token = $this->poll($pairing)->assertOk()->assertJsonPath('data.status', 'approved')->json('data.token');
        $this->poll($pairing)->assertStatus(410)->assertJsonPath('error.code', 'pairing_expired');

        $this->asExtension($token)->getJson('/api/v1/extension/session')->assertOk()->assertJsonPath('data.user.name', $user->name);
        $this->assertDatabaseHas('audit_logs', ['action' => 'extension.connected', 'actor_id' => $user->id]);
    }

    public function test_a_wrong_secret_cannot_collect_the_token(): void
    {
        $pairing = $this->startPairing();
        $this->approve(User::factory()->create(), $pairing['user_code'])->assertOk();

        $this->poll($pairing, str_repeat('x', 64))->assertNotFound();
        $this->poll($pairing)->assertOk()->assertJsonPath('data.status', 'approved');
    }

    public function test_codes_expire_and_cannot_be_approved_twice(): void
    {
        $user = User::factory()->create();
        $pairing = $this->startPairing();

        $this->approve($user, $pairing['user_code'])->assertOk();
        $this->approve(User::factory()->create(), $pairing['user_code'])->assertStatus(422)->assertJsonPath('error.code', 'pairing_code_invalid');

        $late = $this->startPairing();
        $this->travel(11)->minutes();
        $this->approve($user, $late['user_code'])->assertStatus(422)->assertJsonPath('error.code', 'pairing_code_invalid');
        $this->poll($late)->assertStatus(410);
    }

    public function test_approval_needs_an_explicit_confirmation_and_a_verified_account(): void
    {
        $pairing = $this->startPairing();

        $this->actingAs(User::factory()->create())->postJson('/api/v1/extension/pairings/approve', ['user_code' => $pairing['user_code']])
            ->assertUnprocessable();
        $this->approve(User::factory()->unverified()->create(), $pairing['user_code'])->assertForbidden()->assertJsonPath('error.code', 'email_unverified');

        $this->assertNull(ExtensionPairing::query()->find($pairing['pairing_id'])->approved_at);
    }
}
