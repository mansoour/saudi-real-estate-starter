<?php

namespace Tests\Feature\Admin;

use App\Branding\Branding;
use App\Branding\Hero;
use App\Branding\Styling;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\ActsAsStaff;
use Tests\TestCase;

class HeroTest extends TestCase
{
    use ActsAsStaff, RefreshDatabase;

    /**
     * The admin form's payload for the current settings, as the browser sends it.
     *
     * @return array<string, mixed>
     */
    private function form(?array $settings = null): array
    {
        $settings ??= app(Hero::class)->all();
        // The animated hero starts off (the home page opens with the property search); these tests switch it on.
        $settings['enabled'] = true;
        unset($settings['uploads']);
        array_walk_recursive($settings, function (mixed &$value): void {
            if (is_bool($value)) {
                $value = $value ? '1' : '0';
            }
        });
        foreach ($settings['scenes'] as &$scene) {
            unset($scene['key']);
            foreach ($scene['elements'] as &$element) {
                unset($element['role']);
            }
        }

        return $settings;
    }

    public function test_a_hero_button_can_play_a_youtube_video_over_the_page(): void
    {
        $staff = $this->staff();
        $form = $this->form();
        $form['buttons'][1] = [...$form['buttons'][1], 'enabled' => '1', 'action' => 'video', 'video_url' => 'not a youtube link'];

        $this->actingAsStaff($staff)->put(route('admin.homepage.hero.update'), $form)->assertSessionHasErrors('buttons.1.video_url');

        $form['buttons'][1]['video_url'] = 'https://youtu.be/dQw4w9WgXcQ';
        $this->actingAsStaff($staff)->put(route('admin.homepage.hero.update'), $form)->assertSessionHasNoErrors();

        $this->get('/')->assertSee('data-hero-video="dQw4w9WgXcQ"', false)->assertSee('data-hero-video-dialog', false);
        $this->assertSame('dQw4w9WgXcQ', Hero::youtubeId('https://www.youtube.com/watch?v=dQw4w9WgXcQ&t=10'));
    }

    public function test_logo_controls_save_and_hide_both_homepage_logos(): void
    {
        $settings = $this->form();
        $settings['logo'] = ['enabled' => '0', 'scroll' => '1', 'width' => '200', 'target_width' => '72', 'trigger' => '75', 'blur' => '4'];

        $this->actingAsStaff($this->staff())->put(route('admin.homepage.hero.update'), $settings)->assertSessionHasNoErrors();

        $this->assertSame(['enabled' => false, 'scroll' => true, 'trigger' => 75, 'width' => 200, 'target_width' => 72, 'blur' => 4, 'image' => null], app(Hero::class)->all()['logo']);
        $this->get('/')->assertDontSee('data-logo-source', false)->assertDontSee('data-logo-target', false);
    }

    public function test_the_hero_can_have_its_own_logo_picture_and_go_back_to_the_site_logo(): void
    {
        Storage::fake('media');
        $staff = $this->staff();
        $form = $this->form();
        $form['logo']['enabled'] = '1';

        $this->actingAsStaff($staff)->put(route('admin.homepage.hero.update'), [...$form, 'logo_upload' => UploadedFile::fake()->image('hero-logo.png', 400, 120)])->assertSessionHasNoErrors();
        $image = app(Hero::class)->all()['logo']['image'];
        $this->assertStringStartsWith('upload:', (string) $image);
        $this->get('/')->assertSee('data-test="hero-logo-image"', false);

        $this->actingAsStaff($staff)->put(route('admin.homepage.hero.update'), [...$form, 'logo_image_remove' => '1'])->assertSessionHasNoErrors();
        $this->assertNull(app(Hero::class)->all()['logo']['image']);
        $this->get('/')->assertDontSee('data-test="hero-logo-image"', false);
    }

    public function test_logo_is_available_on_plain_hero_and_legacy_saves_preserve_its_settings(): void
    {
        $staff = $this->staff();
        $settings = $this->form();
        $settings['logo']['enabled'] = '1';
        $this->actingAsStaff($staff)->put(route('admin.homepage.hero.update'), $settings)->assertSessionHasNoErrors();
        $settings['enabled'] = '0';
        unset($settings['logo']);

        $this->actingAsStaff($staff)->put(route('admin.homepage.hero.update'), $settings)->assertSessionHasNoErrors();
        // The logo moves into the "why us" section, which starts switched off.
        $this->put(route('admin.homepage.sections.update', 'features'), ['enabled' => '1'])->assertSessionHasNoErrors();

        $this->get('/')->assertSee('data-logo-source', false)->assertSee('data-logo-target', false)->assertSee('data-trigger="80"', false);
        $this->assertSame(180, app(Hero::class)->all()['logo']['width']);
    }

    public function test_logo_dimensions_and_motion_values_are_validated_before_saving(): void
    {
        $settings = $this->form();
        $before = app(Hero::class)->all()['logo'];
        $settings['logo'] = ['enabled' => 'invalid', 'scroll' => 'invalid', 'width' => '500', 'target_width' => '150', 'trigger' => '100', 'blur' => '20'];

        $this->actingAsStaff($this->staff())->put(route('admin.homepage.hero.update'), $settings)
            ->assertSessionHasErrors(['logo.enabled', 'logo.scroll', 'logo.width', 'logo.target_width', 'logo.trigger', 'logo.blur']);

        $this->assertSame($before, app(Hero::class)->all()['logo']);
    }

    public function test_the_home_page_opens_with_scene_one_then_rotates_through_scenes_two_and_three(): void
    {
        $form = $this->form();
        $form['scenes'][2]['enabled'] = '1';
        $this->actingAsStaff($this->staff())->put(route('admin.homepage.hero.update'), $form)->assertSessionHasNoErrors();

        $arabic = $this->withSession(['locale' => 'ar'])->get('/')->assertOk();
        $arabic->assertSee('data-hero', false)
            ->assertSee(__('public.hero.scenes.workspace.title', [], 'ar'))
            ->assertSee(__('public.hero.scenes.assistant.title', [], 'ar'))
            ->assertSee(__('public.hero.scenes.insights.title', [], 'ar'))
            ->assertSee(__('public.hero.buttons.start', [], 'ar'))
            ->assertSee('hero/web/background-1983.webp', false)
            ->assertSee('--hero-title: #0F172A', false)
            ->assertSee('data-test="hero-controls"', false);
        foreach (['laptop', 'document', 'toggle', 'profile', 'checkmark', 'plane', 'phone', 'extension', 'badge', 'tablet', 'globe', 'bell', 'card'] as $role) {
            $arabic->assertSee('data-role="'.$role.'"', false);
        }
        $html = $arabic->getContent();
        // The first scene's title is the page heading; the background (the largest picture) is fetched first, from the head.
        $this->assertMatchesRegularExpression('/<h1 id="hero-title-0" class="hero-title">'.preg_quote(e(__('public.hero.scenes.workspace.title', [], 'ar')), '/').'<\/h1>/u', $html);
        $this->assertMatchesRegularExpression('/<link rel="preload" as="image" href="[^"]*background-1983\.webp"[^>]*fetchpriority="high"/', $html);
        $this->assertSame(1, substr_count($html, 'fetchpriority="high"') - 1, 'one picture, the background, besides its preload');
        // The later scenes' pictures wait until they are needed.
        $this->assertMatchesRegularExpression('/data-src="[^"]*scene-3-[a-z]+\.webp"/', $html);

        $this->withSession(['locale' => 'en'])->get('/')->assertOk()
            ->assertSee(__('public.hero.scenes.workspace.title', [], 'en'))
            ->assertSee(__('public.hero.scenes.workspace.description', ['brand' => app(Branding::class)->name('en')], 'en'))
            ->assertSee(__('public.hero.buttons.start', [], 'en'))->assertSee(__('public.hero.buttons.how', [], 'en'))
            ->assertSee('href="/properties"', false)->assertSee('href="/list-your-property"', false);
    }

    public function test_the_scene_selectors_and_the_pause_button_can_be_hidden_separately(): void
    {
        $staff = $this->staff();
        $this->actingAsStaff($staff)->put(route('admin.homepage.hero.update'), $this->form())->assertSessionHasNoErrors();
        $this->get('/')->assertSee('class="hero-dot"', false)->assertDontSee('data-hero-toggle', false);

        $settings = $this->form();
        $settings['show_pause_button'] = '1';
        $settings['show_scene_buttons'] = '0';
        $this->actingAsStaff($staff)->put(route('admin.homepage.hero.update'), $settings)->assertSessionHasNoErrors();
        $this->get('/')->assertDontSee('class="hero-dot"', false)->assertSee('data-hero-toggle', false);

        $settings['show_scene_buttons'] = '1';
        $settings['show_pause_button'] = '0';
        $this->put(route('admin.homepage.hero.update'), $settings)->assertSessionHasNoErrors();
        $this->get('/')->assertSee('class="hero-dot"', false)->assertDontSee('data-hero-toggle', false);

        $settings['show_scene_buttons'] = '0';
        $this->put(route('admin.homepage.hero.update'), $settings)->assertSessionHasNoErrors();
        $this->get('/')->assertDontSee('data-test="hero-controls"', false);
    }

    public function test_switching_the_hero_off_brings_back_the_previous_introduction(): void
    {
        $settings = $this->form();
        $settings['enabled'] = '0';
        $this->actingAsStaff($this->staff())->put(route('admin.homepage.hero.update'), $settings)->assertSessionHasNoErrors();

        $this->get('/')->assertOk()->assertDontSee('data-hero', false)->assertSee('data-test="home-intro"', false);
    }

    public function test_staff_edit_scene_two_with_an_uploaded_picture_and_its_descent_settings(): void
    {
        Storage::fake('media');
        $owner = $this->staff();
        $settings = $this->form();
        $settings['scenes'][1] = [...$settings['scenes'][1], 'title_en' => 'Write your application with confidence'];
        $settings['scenes'][1]['descent'] = ['enabled' => '1', 'mobile' => '0', 'range' => '90', 'travel' => '120', 'blur' => '0'];
        $settings['scenes'][1]['elements'][3] = [...$settings['scenes'][1]['elements'][3], 'upload' => UploadedFile::fake()->image('writing.png', 600, 400)];
        $settings['scenes'][2]['enabled'] = '0';
        $settings['colors']['title'] = '#112233';
        $settings['buttons'][1] = [...$settings['buttons'][1], 'url' => 'https://example.org/guide', 'new_tab' => '1'];

        $this->actingAsStaff($owner)->put(route('admin.homepage.hero.update'), $settings)
            ->assertSessionHasNoErrors()->assertRedirect(route('admin.homepage.edit').'#hero');

        $saved = app(Hero::class)->all();
        $asset = $saved['scenes'][1]['elements'][3]['asset'];
        $this->assertSame(['enabled' => true, 'mobile' => false, 'range' => 90, 'travel' => 120, 'blur' => 0], $saved['scenes'][1]['descent']);
        $this->assertStringStartsWith('upload:', $asset);
        $file = substr($asset, 7);
        Storage::disk('media')->assertExists('hero/'.$file);
        $this->assertSame([600, 400], $saved['uploads'][$file]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'hero.updated', 'actor_id' => $owner->id]);

        auth()->logout();
        $home = $this->get('/')->assertOk()
            ->assertSee('Write your application with confidence')
            ->assertSee('data-test="hero-controls"', false)
            ->assertSee('data-autoplay="1"', false)
            ->assertSee('data-descent-range="90" data-descent-travel="120" data-descent-mobile="0" data-descent-blur="0"', false)
            ->assertSee('--hero-title: #112233', false)
            ->assertSee('href="https://example.org/guide" class="hero-button hero-button--secondary" data-test="hero-button"', false)
            ->assertSee('target="_blank" rel="noopener noreferrer"', false);
        // Scene 2 follows the first scene, so its uploaded picture waits until it is shown.
        $home->assertSee('data-src="'.route('media.hero', $file).'"', false);
        $this->get(route('media.hero', $file))->assertOk()->assertHeader('Content-Type', 'image/png');
    }

    /** @return array<string, array{string, mixed}> */
    public static function unsafeValues(): array
    {
        return [
            'script link' => ['buttons.0.url', 'javascript:alert(1)'],
            'protocol-relative link' => ['buttons.0.url', '//evil.example'],
            'plain http link' => ['buttons.1.url', 'http://example.org'],
            'colour injection' => ['colors.title', '#ffffff; background:url(x)'],
            'unknown picture' => ['scenes.0.elements.0.asset', '../../.env'],
            'enabled scene without a title' => ['scenes.1.title_ar', ''],
            'descent range too long' => ['scenes.1.descent.range', '400'],
            'descent too shallow' => ['scenes.1.descent.travel', '10'],
            'blur too strong' => ['scenes.2.descent.blur', '40'],
            'unknown anchor' => ['scenes.1.elements.0.anchor', 'top'],
            'entrance too slow' => ['scenes.2.elements.1.enter_duration', '9000'],
            'too fast rotation' => ['duration', '1'],
            'position off the stage' => ['scenes.0.elements.0.x', '140'],
            'unknown entrance' => ['scenes.0.elements.0.enter', 'spin'],
        ];
    }

    #[DataProvider('unsafeValues')]
    public function test_unsafe_or_incomplete_values_are_refused_and_nothing_is_saved(string $field, mixed $value): void
    {
        $settings = $this->form();
        data_set($settings, $field, $value);

        $this->actingAsStaff($this->staff())->put(route('admin.homepage.hero.update'), $settings)->assertSessionHasErrors($field);

        $this->assertDatabaseMissing('settings', ['key' => 'hero']);
    }

    public function test_uploaded_pictures_are_cropped_to_the_object_so_they_keep_their_size(): void
    {
        Storage::fake('media');
        // A 600×400 transparent canvas with a 200×200 object, like artwork exported with wide margins.
        $canvas = imagecreatetruecolor(600, 400);
        imagealphablending($canvas, false);
        imagesavealpha($canvas, true);
        imagefill($canvas, 0, 0, imagecolorallocatealpha($canvas, 0, 0, 0, 127));
        imagefilledrectangle($canvas, 100, 50, 299, 249, imagecolorallocatealpha($canvas, 24, 61, 50, 0));
        ob_start();
        imagepng($canvas);
        $png = ob_get_clean();

        $settings = $this->form();
        $settings['scenes'][1]['elements'][1]['upload'] = UploadedFile::fake()->createWithContent('document.png', $png);
        $this->actingAsStaff($this->staff())->put(route('admin.homepage.hero.update'), $settings)->assertSessionHasNoErrors();

        $saved = app(Hero::class)->all();
        $file = substr($saved['scenes'][1]['elements'][1]['asset'], 7);
        // The object plus 1% padding (6px) on each side.
        $this->assertSame([212, 212], $saved['uploads'][$file]);
        $this->assertSame([212, 212], array_slice(getimagesizefromstring(Storage::disk('media')->get('hero/'.$file)), 0, 2));
    }

    public function test_only_raster_pictures_can_be_uploaded(): void
    {
        Storage::fake('media');
        $settings = $this->form();
        $settings['scenes'][0]['elements'][0]['upload'] = UploadedFile::fake()->createWithContent('art.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
        $settings['background_upload'] = UploadedFile::fake()->image('small.jpg', 400, 200);

        $this->actingAsStaff($this->staff())->put(route('admin.homepage.hero.update'), $settings)
            ->assertSessionHasErrors(['scenes.0.elements.0.upload', 'background_upload']);

        $this->assertSame([], Storage::disk('media')->allFiles());
    }

    public function test_reset_restores_hero_defaults_only_and_asks_first(): void
    {
        $owner = $this->staff();
        $settings = $this->form();
        $settings['scenes'][0]['title_en'] = 'Changed title';
        $settings['colors']['primary_bg'] = '#000000';
        $this->actingAsStaff($owner)->put(route('admin.homepage.hero.update'), $settings);
        $styling = app(Styling::class)->defaults();
        $styling['light']['primary'] = '#123456';
        $this->put(route('admin.branding.styling.update'), $styling);

        $this->get(route('admin.homepage.edit'))->assertOk()
            ->assertSee('data-test="hero-settings"', false)
            ->assertSee(__('admin.hero.reset_confirm'), false);
        $this->post(route('admin.homepage.hero.reset'))->assertRedirect(route('admin.homepage.edit').'#hero');

        $hero = app(Hero::class)->all();
        $this->assertSame(Hero::COLORS, $hero['colors']);
        $this->assertSame(__('public.hero.scenes.workspace.title', [], 'en'), $hero['scenes'][0]['title_en']);
        $this->assertSame('#123456', app(Styling::class)->all()['light']['primary']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'hero.reset', 'actor_id' => $owner->id]);
    }

    public function test_restoring_one_scene_leaves_the_other_scenes_and_shared_settings_alone(): void
    {
        $owner = $this->staff();
        $settings = $this->form();
        $settings['scenes'][0]['title_en'] = 'Scene one changed';
        $settings['scenes'][2]['title_en'] = 'Scene three changed';
        $settings['scenes'][2]['descent']['blur'] = '0';
        $settings['scenes'][2]['elements'][0]['w'] = '30';
        $settings['colors']['title'] = '#112233';
        $this->actingAsStaff($owner)->put(route('admin.homepage.hero.update'), $settings)->assertSessionHasNoErrors();

        $this->get(route('admin.homepage.edit'))->assertSee('data-test="hero-scene-reset"', false);
        $this->post(route('admin.homepage.hero.scene.reset', 2))->assertRedirect(route('admin.homepage.edit').'#hero');

        $hero = app(Hero::class)->all();
        $this->assertSame(app(Hero::class)->defaults()['scenes'][2], $hero['scenes'][2]);
        $this->assertSame('Scene one changed', $hero['scenes'][0]['title_en']);
        $this->assertSame('#112233', $hero['colors']['title']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'hero.scene_reset', 'actor_id' => $owner->id]);
        $this->post(route('admin.homepage.hero.scene.reset', 7))->assertNotFound();
    }

    public function test_a_picture_whose_file_is_missing_is_skipped_and_flagged_for_staff(): void
    {
        Storage::fake('media');
        $settings = app(Hero::class)->all();
        $settings['enabled'] = true;
        $settings['scenes'][0]['elements'][1]['asset'] = 'upload:abcdefghijklmnop.png';
        $settings['background'] = 'upload:qrstuvwxyzabcdef.webp';
        // Written directly, as if the files were removed from storage after saving.
        DB::table('settings')->insert(['key' => 'hero', 'value' => json_encode($settings), 'created_at' => now(), 'updated_at' => now()]);
        Cache::flush();

        $home = $this->get('/')->assertOk()->assertSee('data-role="laptop"', false);
        $home->assertDontSee('scene-1-document.webp', false)->assertDontSee('data-test="hero-background"', false);

        $this->actingAsStaff($this->staff())->get(route('admin.homepage.edit'))->assertOk()
            ->assertSee('data-test="hero-missing"', false);
    }

    public function test_guests_and_staff_without_branding_permission_cannot_change_the_hero(): void
    {
        $this->put(route('admin.homepage.hero.update'), [])->assertRedirect(route('login'));
        $this->post(route('admin.homepage.hero.reset'))->assertRedirect(route('login'));
        $this->actingAsStaff($this->staff('support'));
        $this->put(route('admin.homepage.hero.update'), $this->form())->assertForbidden();
        $this->post(route('admin.homepage.hero.reset'))->assertForbidden();
        $this->assertDatabaseMissing('settings', ['key' => 'hero']);
        $this->get('/media/hero/not-a-file.png')->assertNotFound();
    }
}
