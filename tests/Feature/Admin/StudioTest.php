<?php

namespace Tests\Feature\Admin;

use App\Models\SocialPost;
use App\Services\Studio\Templates;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\ActsAsStaff;
use Tests\Concerns\FakesGemini;
use Tests\TestCase;

class StudioTest extends TestCase
{
    use ActsAsStaff, FakesGemini, RefreshDatabase;

    public function test_staff_set_the_default_template_and_the_list_order_and_each_idea_can_choose_its_own(): void
    {
        $owner = $this->staff('owner');
        $idea = SocialPost::query()->create(['kind' => 'announcement', 'label' => 'Fixture idea', 'status' => 'idea']);
        $designed = fn (string $query = '') => $this->actingAsStaff($owner)->get(route('admin.studio.design', $idea).$query)->assertOk()->viewData('template');

        // Until a default is chosen, each kind starts with its own template.
        $this->assertSame(Templates::FOR_KIND['announcement'], $designed());

        $this->actingAsStaff($owner)->put(route('admin.studio.templates.options'), ['default' => 'poster', 'order' => ['card', 'poster', 'card', 'nothing']])
            ->assertSessionHasErrors('order.3');
        $this->actingAsStaff($owner)->put(route('admin.studio.templates.options'), ['default' => 'poster', 'order' => ['card', 'poster']])
            ->assertRedirect(route('admin.studio.templates'));
        $this->assertSame(['card', 'poster', 'classic'], array_slice(app(Templates::class)->ordered(), 0, 3), 'the chosen ones first, then the rest as the site lists them');
        $this->assertCount(count(Templates::names()), app(Templates::class)->ordered());
        $this->assertSame('poster', $designed());
        $this->actingAsStaff($owner)->get(route('admin.studio.design', $idea))
            ->assertSeeInOrder(['value="card"', 'value="poster"', 'value="classic"'], false);

        // The idea's form: its own template, then the design page opens with it; one picked but not saved yet comes along.
        $this->actingAsStaff($owner)->get(route('admin.studio.index'))->assertSee('data-test="studio-template"', false)
            ->assertSee(__('studio.template_default', ['name' => __('studio.templates.names.poster')]));
        $this->actingAsStaff($owner)->put(route('admin.studio.update', $idea), ['status' => 'idea', 'template' => 'split'])->assertSessionHasNoErrors();
        $this->assertSame('split', $designed());
        $this->assertSame('quote', $designed('?template=quote'));
        $this->assertSame('split', $designed('?template=nothing'));
        $this->actingAsStaff($owner)->put(route('admin.studio.update', $idea), ['status' => 'idea', 'template' => 'nothing'])->assertSessionHasErrors('template');
        $this->actingAsStaff($owner)->put(route('admin.studio.update', $idea), ['status' => 'idea', 'template' => ''])->assertSessionHasNoErrors();
        $this->assertSame('poster', $designed(), 'empty: back to the default');
    }

    public function test_staff_archive_change_or_delete_several_ideas_at_once(): void
    {
        Storage::fake('media');
        $owner = $this->staff('owner');
        [$first, $second, $third] = collect(range(1, 3))->map(fn (int $n) => SocialPost::query()->create(['kind' => 'custom', 'label' => 'Fixture idea '.$n, 'status' => 'idea']))->all();
        $third->update(['status' => 'scheduled', 'scheduled_at' => now()->addDay(), 'images' => [['file' => 'studio/'.$third->id.'/ar-square-1.png', 'locale' => 'ar', 'size' => 'square']]]);
        Storage::disk('media')->put('studio/'.$third->id.'/ar-square-1.png', 'fixture');

        $this->actingAsStaff($owner)->get(route('admin.studio.index'))->assertSee('data-test="studio-bulk"', false)->assertSee('name="ids[]"', false);
        $this->actingAsStaff($owner)->post(route('admin.studio.bulk'), ['action' => 'status', 'status' => 'scheduled', 'ids' => [$first->id]])->assertSessionHasErrors('status');
        $this->actingAsStaff($owner)->post(route('admin.studio.bulk'), ['action' => 'status', 'status' => 'archived', 'ids' => [$first->id, $third->id]])->assertSessionHas('status', 'studio-bulk-updated');
        $this->assertSame(['archived', 'archived', null], [$first->fresh()->status, $third->fresh()->status, $third->fresh()->scheduled_at], 'a scheduled one leaves the queue');

        // Archived ideas leave the to-do list and have their own tab.
        $this->actingAsStaff($owner)->get(route('admin.studio.index'))->assertSee('Fixture idea 2')->assertDontSee('Fixture idea 1');
        $this->actingAsStaff($owner)->get(route('admin.studio.index', ['status' => 'archived']))->assertSee('Fixture idea 1')->assertSee(__('studio.statuses.archived'));

        $this->actingAsStaff($owner)->post(route('admin.studio.bulk'), ['action' => 'delete', 'ids' => [$second->id, $third->id]])->assertSessionHas('status', 'studio-bulk-deleted');
        $this->assertSame([$first->id], SocialPost::query()->pluck('id')->all());
        Storage::disk('media')->assertMissing('studio/'.$third->id.'/ar-square-1.png');
    }

    public function test_a_picture_too_large_for_the_server_as_a_png_is_kept_as_a_jpeg(): void
    {
        Storage::fake('media');
        $owner = $this->staff('owner');
        $idea = SocialPost::query()->create(['kind' => 'custom', 'label' => 'Fixture idea', 'status' => 'idea']);

        $this->actingAsStaff($owner)->get(route('admin.studio.design', $idea))->assertSee('maxUpload', false)->assertSee('data-save-status', false);
        $this->actingAsStaff($owner)->postJson(route('admin.studio.images.store', $idea), ['image' => UploadedFile::fake()->image('design.jpg', 1080, 1920), 'locale' => 'ar', 'size' => 'story'])->assertOk();

        $this->assertStringEndsWith('.jpg', $idea->fresh()->images[0]['file']);
        $this->actingAsStaff($owner)->get(route('admin.studio.images.show', [$idea, 0]))->assertDownload('saas-'.$idea->id.'-ar-story.jpg');
    }

    public function test_staff_change_a_templates_defaults_only_with_known_settings_and_reset_them(): void
    {
        $owner = $this->staff('owner');
        $page = $this->actingAsStaff($owner)->get(route('admin.studio.templates'))->assertOk()->assertSee(__('studio.templates.names.highlight'))->assertSee('data-template-previews', false);
        $this->assertSame(count(Templates::names()), substr_count($page->getContent(), 'data-preview="'));
        $this->actingAsStaff($owner)->get(route('admin.studio.templates.edit', 'card'))->assertOk()->assertSee('data-studio-designer', false);

        $this->actingAsStaff($owner)->putJson(route('admin.studio.templates.update', 'card'), ['settings' => [
            'logo_background' => true, 'overlay' => 180, 'layout' => 'nowhere', 'shapes' => 'dots', 'colour' => 'red',
            'shape_corner' => 'bottom-start', 'shape_direction' => 'sideways', 'shape_flip' => '1', 'align' => 'end',
        ]])->assertOk()->assertJsonPath('settings.logo_background', true)->assertJsonPath('settings.overlay', 100)
            ->assertJsonPath('settings.layout', Templates::defaults('card')['layout'])->assertJsonPath('settings.shapes', 'dots')
            ->assertJsonPath('settings.shape_corner', 'bottom-start')->assertJsonPath('settings.shape_direction', 'along')->assertJsonPath('settings.shape_flip', true)->assertJsonPath('settings.align', 'end');
        $this->assertArrayNotHasKey('colour', app(Templates::class)->all()['card']);

        $this->actingAsStaff($owner)->post(route('admin.studio.templates.reset', 'card'))->assertRedirect(route('admin.studio.templates'));
        $this->assertSame(Templates::defaults('card'), app(Templates::class)->all()['card']);
        $this->actingAsStaff($owner)->get(route('admin.studio.templates.edit', 'nothing'))->assertNotFound();
    }

    public function test_staff_add_their_own_ideas_and_others_cannot_open_the_studio(): void
    {
        $this->actingAsStaff($this->staff('owner'))->post(route('admin.studio.store'), ['label' => 'Fixture idea: tips for IELTS'])
            ->assertRedirect(route('admin.studio.index'));
        $this->assertDatabaseHas('social_posts', ['kind' => 'custom', 'label' => 'Fixture idea: tips for IELTS', 'status' => 'idea']);

        $this->actingAsStaff($this->staff('support'))->get(route('admin.studio.index'))->assertForbidden();
    }
}
