<?php

namespace Tests\Feature\Api;

use App\Jobs\SendAnnouncementJob;
use App\Models\User;
use App\Notifications\MemberNotification;
use App\Settings\SettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ActsAsStaff;
use Tests\TestCase;

class ExtensionHomeTest extends TestCase
{
    use ActsAsStaff, RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
    }

    private function asExtension(): static
    {
        $pairing = $this->postJson('/api/v1/extension/pairings', ['extension_version' => '0.1.0'])->json('data');
        $this->actingAs($this->user)->postJson('/api/v1/extension/pairings/approve', ['user_code' => $pairing['user_code'], 'confirmed' => true])->assertOk();
        $this->app['auth']->forgetGuards();
        $token = $this->postJson("/api/v1/extension/pairings/{$pairing['pairing_id']}/token", ['secret' => $pairing['secret']])->json('data.token');
        $this->app['auth']->forgetGuards();

        return $this->withToken($token);
    }

    public function test_versions_older_than_the_minimum_are_refused_with_the_update_link(): void
    {
        $extension = $this->asExtension();
        app(SettingsService::class)->update(['extension.minimum_version' => '0.2.0', 'extension.store_url' => 'https://chromewebstore.google.com/detail/fixture'], $this->staff('owner'));
        $this->app['auth']->forgetGuards();

        $extension->withHeader('X-Extension-Version', '0.1.9')->getJson('/api/v1/extension/session')->assertStatus(426)
            ->assertJsonPath('error.code', 'extension_outdated')
            ->assertJsonPath('error.params.minimum', '0.2.0')
            ->assertJsonPath('error.params.store_url', 'https://chromewebstore.google.com/detail/fixture');
        // Too old to send its version at all.
        $extension->withHeaders(['X-Extension-Version' => ''])->getJson('/api/v1/extension/session')->assertStatus(426);
        $extension->withHeader('X-Extension-Version', '0.2.0')->getJson('/api/v1/extension/session')->assertOk();
        $this->flushHeaders()->postJson('/api/v1/extension/pairings', ['extension_version' => '0.1.0'])->assertStatus(426);
    }

    public function test_alerts_list_the_members_notifications_and_can_be_marked_read(): void
    {
        $this->user->notify(new MemberNotification('announcement', ['title' => 'Fixture announcement'], '/app'));
        $extension = $this->asExtension();

        $extension->getJson('/api/v1/extension/notifications')->assertOk()->assertJsonPath('data.unread', 1)->assertJsonPath('data.alerts', true)->assertJsonCount(1, 'data.items');
        $extension->postJson('/api/v1/extension/notifications/read-all')->assertNoContent();
        $this->assertSame(0, $this->user->unreadNotifications()->count());

        // The website's own token cannot read them through the extension's address.
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->user)->getJson('/api/v1/extension/notifications')->assertForbidden();
    }

    public function test_announcements_can_go_to_members_using_the_extension_and_staff_see_the_extension_page(): void
    {
        $this->asExtension()->getJson('/api/v1/extension/session')->assertOk();
        User::factory()->create(); // without the extension

        $this->assertSame([$this->user->id], SendAnnouncementJob::audience('extension')->pluck('id')->all());

        $this->app['auth']->forgetGuards();
        $this->actingAsStaff($this->staff('owner'))->get(route('admin.extension.index'))->assertOk()
            ->assertSee('data-test="extension-counts"', false)->assertSee('0.1.0');
    }
}
