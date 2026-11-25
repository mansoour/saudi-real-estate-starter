<?php

namespace Tests\Feature\Api;

use App\Billing\Entitlements;
use App\Models\User;
use App\Notifications\QueuedVerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MeAndLocaleTest extends TestCase
{
    use RefreshDatabase;

    public function test_me_returns_only_the_selected_fields(): void
    {
        $user = User::factory()->create(['locale' => 'ar']);
        Sanctum::actingAs($user);

        $this->getJson('/api/v1/me')
            ->assertOk()
            ->assertExactJson(['data' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'email_verified' => true,
                'avatar_url' => null,
                'plan' => app(Entitlements::class)->planFor($user)?->localized('name', 'ar'),
                'locale' => 'ar',
                'preferred_locale' => 'ar',
                'capabilities' => ['access_admin' => false],
                // The free plan: tasks, the extension, basic AI and the assistant, and the community.
                'features' => [
                    'languages' => true, 'tasks' => true, 'extension' => true,
                    'ai_basic' => true, 'ai_writing' => false, 'ai_review' => false, 'chat_assistant' => true,
                    'community_post' => true, 'community_pictures' => true, 'profile_comments' => true,
                    'priority_support' => false, 'export' => true,
                ],
                'allowances' => ['ai_basic' => ['used' => 0, 'limit' => 5]],
                // The free plan's one-month trial from sign-up.
                'trial' => ['ends_on' => $user->trial_ends_at->timezone(config('saas.business_timezone'))->format('Y-m-d'), 'ended' => false, 'plan' => null],
            ]]);
    }

    public function test_admin_capability_follows_the_permission_not_the_role_name(): void
    {
        $user = User::factory()->create();
        $user->assignRole('translator');
        Sanctum::actingAs($user);

        $this->getJson('/api/v1/me')->assertJsonPath('data.capabilities.access_admin', true);
    }

    public function test_a_token_client_can_save_the_account_language(): void
    {
        $user = User::factory()->create(['locale' => null]);
        Sanctum::actingAs($user);

        $this->putJson('/api/v1/locale', ['locale' => 'ar'])
            ->assertOk()
            ->assertExactJson(['data' => ['locale' => 'ar', 'direction' => 'rtl']]);

        $this->assertSame('ar', $user->fresh()->locale);
    }

    public function test_a_browser_guest_can_choose_a_language_for_the_session(): void
    {
        // Sanctum starts a session only for first-party browser requests (same-origin Referer).
        $this->withHeader('Referer', config('app.url').'/app')
            ->putJson('/api/v1/locale', ['locale' => 'ar'])
            ->assertOk();

        $this->get('/app')->assertSee('<html lang="ar" dir="rtl">', false);
    }

    public function test_an_unverified_member_can_ask_for_the_verification_email_again(): void
    {
        Notification::fake();
        $user = User::factory()->unverified()->create();
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/me/verification-email')->assertAccepted()->assertJsonPath('data.sent', true);

        Notification::assertSentTo($user, QueuedVerifyEmail::class);
    }

    public function test_a_verified_member_is_not_sent_another_verification_email(): void
    {
        Notification::fake();
        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/v1/me/verification-email')->assertOk()->assertJsonPath('data.verified', true);

        Notification::assertNothingSent();
    }
}
