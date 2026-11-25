<?php

namespace Tests\Feature;

use App\Billing\FeatureUsage;
use App\Billing\UsageReport;
use App\Models\ExtensionRemoval;
use App\Models\ExtensionRemovalReason;
use App\Models\User;
use App\Settings\SettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\Concerns\ActsAsStaff;
use Tests\TestCase;

/**
 * Extension 1.0: the welcome after installing, what is new after a major update, the video, the
 * removal question and its answers in admin, and the version and video the extension reads.
 * Fictional answers (test data).
 */
class ExtensionReleaseTest extends TestCase
{
    use ActsAsStaff, RefreshDatabase;

    private function linkedExtension(User $user): static
    {
        $pairing = $this->postJson('/api/v1/extension/pairings', ['extension_version' => '1.0.0'])->json('data');
        $this->actingAs($user)->postJson('/api/v1/extension/pairings/approve', ['user_code' => $pairing['user_code'], 'confirmed' => true])->assertOk();
        $this->app['auth']->forgetGuards();
        $token = $this->postJson("/api/v1/extension/pairings/{$pairing['pairing_id']}/token", ['secret' => $pairing['secret']])->json('data.token');
        $this->app['auth']->forgetGuards();

        return $this->withToken($token);
    }

    public function test_the_extensions_page_welcomes_after_installing_shows_whats_new_and_the_video(): void
    {
        $this->get(route('extension'))->assertOk()->assertDontSee('data-test="extension-welcome"', false)->assertDontSee('data-test="extension-video"', false);
        $this->get(route('about'))->assertOk()->assertDontSee('data-test="about-video"', false);

        // Its own page: how to link it after installing, what is new after a major update.
        $this->get(route('extension.welcome'))->assertOk()
            ->assertSee('data-test="extension-welcome"', false)->assertSee(__('public.extension.welcome.steps.approve'))->assertSee('noindex', false);
        $this->get(route('extension.welcome', ['updated' => '1.0.0']))->assertOk()
            ->assertSee(__('public.extension.welcome.updated_title', ['version' => '1.0.0']))->assertSee(__('public.extension.welcome.new.steps'))
            ->assertDontSee(__('public.extension.welcome.steps.approve'));
        $this->get(route('extension.welcome', ['updated' => '<script>']))->assertOk()->assertSee(__('public.extension.welcome.steps.approve'));

        app(SettingsService::class)->update(['extension.video_url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ'], User::factory()->create());
        $this->get(route('extension'))->assertSee('youtube-nocookie.com/embed/dQw4w9WgXcQ', false);
        $this->get(route('extension.welcome'))->assertSee('youtube-nocookie.com/embed/dQw4w9WgXcQ', false)->assertSee(__('public.extension.video_title'));
        $this->get(route('about'))->assertSee('data-test="about-video"', false)->assertSee('youtube-nocookie.com/embed/dQw4w9WgXcQ', false);
    }

    public function test_a_removal_answer_is_kept_and_counted_for_staff(): void
    {
        $this->get(route('extension.removed', ['v' => '1.0.0', 'lang' => 'en']))->assertOk()->assertSee('name="version" value="1.0.0"', false)->assertSee('noindex', false);

        $this->post(route('extension.removed.store'), ['reasons' => ['not_working', 'other'], 'comment' => 'Fixture: the form on my university did not fill.', 'version' => '1.0.0'])
            ->assertRedirect(route('extension.removed'));
        $this->get(route('extension.removed'))->assertSee('data-test="removal-thanks"', false);

        // Nothing chosen, an unknown reason, or the field only bots fill: refused.
        $this->post(route('extension.removed.store'), ['reasons' => []])->assertSessionHasErrors('reasons');
        $this->post(route('extension.removed.store'), ['reasons' => ['hacked']])->assertSessionHasErrors('reasons.0');
        $this->post(route('extension.removed.store'), ['reasons' => ['other'], 'website' => 'spam.test'])->assertSessionHasErrors('website');

        $removal = ExtensionRemoval::query()->sole();
        $this->assertSame([['not_working', 'other'], '1.0.0', null], [$removal->reasons, $removal->version, $removal->user_id]);

        $this->actingAsStaff($this->staff('owner'))->get(route('admin.extension.removals'))->assertOk()
            ->assertSee('Fixture: the form on my university did not fill.')
            ->assertSeeInOrder(['data-test="removal-reason-not_working"', '1', '1'], false);
        $this->actingAsStaff($this->staff('translator'))->get(route('admin.extension.removals'))->assertForbidden();
    }

    public function test_staff_edit_add_and_remove_the_reasons_and_old_answers_keep_theirs(): void
    {
        $owner = $this->staff('owner');
        $privacy = ExtensionRemovalReason::query()->where('key', 'privacy')->sole();
        $this->post(route('extension.removed.store'), ['reasons' => ['privacy']])->assertRedirect();

        // Reworded.
        $this->actingAsStaff($owner)->put(route('admin.extension.removals.reasons.update', $privacy), ['label' => ['en' => 'Fixture: privacy worries', 'ar' => 'مخاوف الخصوصية']])
            ->assertRedirect(route('admin.extension.removals'));
        $this->get(route('extension.removed', ['lang' => 'en']))->assertSee('Fixture: privacy worries');

        // A new one, offered on the page and accepted.
        $this->actingAsStaff($owner)->post(route('admin.extension.removals.reasons.store'), ['label' => ['en' => 'Fixture: too slow', 'ar' => 'بطيئة']])->assertRedirect();
        $slow = ExtensionRemovalReason::query()->where('key', 'fixture_too_slow')->sole();
        $this->get(route('extension.removed', ['lang' => 'en']))->assertSee('Fixture: too slow');
        $this->post(route('extension.removed.store'), ['reasons' => [$slow->key]])->assertSessionHasNoErrors();

        // Removed: gone from the page and refused, still naming the answer that chose it; then put back.
        $this->actingAsStaff($owner)->delete(route('admin.extension.removals.reasons.destroy', $privacy))->assertRedirect();
        $this->get(route('extension.removed', ['lang' => 'en']))->assertDontSee('Fixture: privacy worries');
        $this->post(route('extension.removed.store'), ['reasons' => ['privacy']])->assertSessionHasErrors('reasons.0');
        $this->actingAsStaff($owner)->get(route('admin.extension.removals'))->assertSee('Fixture: privacy worries')->assertSee(__('admin.extension_removals.removed'));
        $this->actingAsStaff($owner)->post(route('admin.extension.removals.reasons.restore', $privacy->id))->assertRedirect();
        $this->assertFalse($privacy->fresh()->trashed());

        // Dragged into a new order: the page follows it; a removed reason cannot be ordered.
        $ids = ExtensionRemovalReason::query()->ordered()->pluck('id')->reverse()->values()->all();
        $this->actingAsStaff($owner)->postJson(route('admin.extension.removals.reasons.order'), ['ids' => $ids])->assertNoContent();
        $this->assertSame($ids, ExtensionRemovalReason::query()->ordered()->pluck('id')->all());
        $this->get(route('extension.removed', ['lang' => 'en']))->assertSeeInOrder(['Fixture: too slow', 'Another reason', 'It did not work']);
        $this->actingAsStaff($owner)->get(route('admin.extension.removals'))->assertSee('draggable="true"', false);

        // Staff who may see the answers but not change settings cannot edit them.
        Role::findOrCreate('extension_viewer', 'web')->givePermissionTo(['admin.access', 'users.activity']);
        $viewer = $this->staff('extension_viewer');
        $this->actingAsStaff($viewer)->get(route('admin.extension.removals'))->assertOk()->assertDontSee('data-test="add-reason"', false);
        $this->actingAsStaff($viewer)->post(route('admin.extension.removals.reasons.store'), ['label' => ['en' => 'Fixture: nope']])->assertForbidden();
        $this->actingAsStaff($viewer)->postJson(route('admin.extension.removals.reasons.order'), ['ids' => $ids])->assertForbidden();
        $this->actingAsStaff($viewer)->get(route('admin.extension.removals'))->assertDontSee('draggable="true"', false);
    }

    public function test_the_extension_reads_the_latest_version_and_the_video(): void
    {
        app(SettingsService::class)->update(['extension.latest_version' => '1.0.0', 'extension.video_url' => 'https://youtu.be/dQw4w9WgXcQ'], User::factory()->create());
        $extension = $this->linkedExtension(User::factory()->create());

        $extension->getJson('/api/v1/extension/notifications')->assertOk()->assertJsonPath('data.latest_version', '1.0.0');
        $extension->getJson('/api/v1/extension/home')->assertOk()->assertJsonPath('data.video_url', 'https://youtu.be/dQw4w9WgXcQ');
    }

    public function test_the_extensions_usage_tab_has_every_row_and_figure_of_the_usage_page(): void
    {
        $member = User::factory()->create();
        $usage = $this->linkedExtension($member)->getJson('/api/v1/extension/usage')->assertOk()->json('data');

        $this->assertSame(app(UsageReport::class)->rows($member), $usage['rows']);
        $this->assertSame(app(FeatureUsage::class)->buysExtra($member), $usage['buys_extra']);
        $this->assertContains('ai_writing', array_column($usage['rows'], 'code'));
    }
}
