<?php

namespace Tests\Feature\Admin;

use App\Branding\Hero;
use App\Branding\Homepage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Number;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\ActsAsStaff;
use Tests\TestCase;

class HomepageTest extends TestCase
{
    use ActsAsStaff, RefreshDatabase;

    public function test_homepage_controls_live_separately_from_branding_and_the_old_styling_address_redirects(): void
    {
        $this->actingAsStaff($this->staff())->get(route('admin.homepage.edit'))->assertOk()
            ->assertSee('data-test="hero-settings"', false)->assertSee('data-test="homepage-section-final"', false);
        $this->get(route('admin.branding.edit'))->assertOk()->assertSee('data-test="styling-preview"', false)->assertDontSee('data-test="hero-settings"', false);
        $this->get(route('admin.styling.edit'))->assertRedirect(route('admin.branding.edit').'#styling');
    }

    public function test_section_changes_are_localized_escaped_and_preserve_other_sections(): void
    {
        $owner = $this->staff();
        $this->actingAsStaff($owner)->put(route('admin.homepage.sections.update', 'community'), ['enabled' => '0'])->assertRedirect();
        $this->put(route('admin.homepage.sections.update', 'features'), [
            'enabled' => '1', 'texts' => ['public__home__features_title' => ['en' => 'Fixture <script>alert(1)</script>', 'ar' => 'Fixture Arabic title']],
        ])->assertSessionHasNoErrors()->assertRedirect(route('admin.homepage.edit'));

        $this->assertFalse(app(Homepage::class)->enabled('community'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'homepage.updated', 'actor_id' => $owner->id]);
        $this->get('/')->assertOk()->assertSee('Fixture &lt;script&gt;', false)->assertDontSee('<script>alert(1)</script>', false)
            ->assertDontSee('id="community-title"', false);
        $this->withSession(['locale' => 'ar'])->get('/')->assertSee('Fixture Arabic title');
    }

    public function test_the_whole_hero_can_be_hidden_without_changing_its_saved_scenes(): void
    {
        $this->actingAsStaff($this->staff())->put(route('admin.homepage.sections.update', 'hero'), ['enabled' => '0'])->assertSessionHasNoErrors();
        $this->get('/')->assertDontSee('data-hero', false)->assertSee('data-test="home-stats"', false);
        $this->assertTrue(app(Hero::class)->all()['enabled']);
    }

    public function test_localized_banners_and_links_follow_pricing_and_preserve_each_other_on_replacement(): void
    {
        // A store's homepage leaves plans out until staff switch the section on.
        app(Homepage::class)->saveSection('pricing', ['enabled' => true], $this->staff());
        Storage::fake('media');
        $this->actingAsStaff($this->staff())->put(route('admin.homepage.sections.update', 'banner'), [
            'enabled' => '1', 'banner_ar' => UploadedFile::fake()->image('ar.png', 1200, 300),
            'banner_en' => UploadedFile::fake()->image('en.webp', 1200, 300),
            'banner_ar_url' => '/programs', 'banner_en_url' => 'https://example.test/banner',
        ])->assertSessionHasNoErrors();
        $arabic = app(Homepage::class)->banner('ar');
        $english = app(Homepage::class)->banner('en');

        $this->assertSame(1200, $english['width']);
        $this->assertSame(300, $english['height']);
        $this->get('/')->assertSeeInOrder(['data-test="home-pricing"', 'data-test="home-banner"'], false)
            ->assertSee($english['url'], false)->assertSee('href="https://example.test/banner"', false)->assertDontSee($arabic['url'], false);
        $this->withSession(['locale' => 'ar'])->get('/')->assertSee($arabic['url'], false)->assertSee('href="/programs"', false)->assertDontSee($english['url'], false);
        $this->get($english['url'])->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->get(route('admin.homepage.edit'))->assertSee('name="banner_ar"', false)->assertSee($arabic['url'], false);

        $this->put(route('admin.homepage.sections.update', 'banner'), [
            'enabled' => '1', 'banner_en' => UploadedFile::fake()->image('new.jpg', 1000, 250), 'banner_en_url' => '',
        ])->assertSessionHasNoErrors();
        $this->assertSame($arabic['file'], app(Homepage::class)->banner('ar')['file']);
        $this->assertNull(app(Homepage::class)->banner('en')['link']);
        Storage::disk('media')->assertMissing('homepage/banners/'.$english['file']);
        $this->get($english['url'])->assertNotFound();
    }

    public function test_missing_removed_and_disabled_banners_do_not_render_and_other_sections_are_independent(): void
    {
        Storage::fake('media');
        $this->get('/')->assertDontSee('data-test="home-banner"', false);
        $this->actingAsStaff($this->staff())->put(route('admin.homepage.sections.update', 'banner'), [
            'enabled' => '1', 'banner_en' => UploadedFile::fake()->image('en.png', 800, 200),
        ])->assertSessionHasNoErrors();
        $this->put(route('admin.homepage.sections.update', 'testimonials'), ['enabled' => '0'])->assertSessionHasNoErrors();
        $this->get('/')->assertSee('data-test="home-banner"', false);
        $this->withSession(['locale' => 'ar'])->get('/')->assertDontSee('data-test="home-banner"', false);
        $this->put(route('admin.homepage.sections.update', 'banner'), ['enabled' => '0'])->assertSessionHasNoErrors();
        $this->withSession(['locale' => 'en'])->get('/')->assertDontSee('data-test="home-banner"', false);
        $this->assertNotNull(app(Homepage::class)->banner('en'));
        $this->put(route('admin.homepage.sections.update', 'banner'), ['enabled' => '1', 'remove_en' => '1'])->assertSessionHasNoErrors();
        $this->assertNull(app(Homepage::class)->banner('en'));
        $this->get('/')->assertDontSee('data-test="home-banner"', false);
    }

    public function test_banner_uploads_validate_image_type_and_size_before_storing_files(): void
    {
        Storage::fake('media');
        $this->actingAsStaff($this->staff())->put(route('admin.homepage.sections.update', 'banner'), [
            'enabled' => '1', 'banner_en' => UploadedFile::fake()->create('script.svg', 5, 'image/svg+xml'),
            'banner_ar' => UploadedFile::fake()->image('small.png', 100, 100),
        ])->assertSessionHasErrors(['banner_en', 'banner_ar']);

        $this->assertNull(app(Homepage::class)->banner('en'));
        $this->assertSame([], Storage::disk('media')->allFiles('homepage/banners'));
    }

    public function test_labeled_testimonial_samples_follow_pricing_and_are_editable_and_optional(): void
    {
        // A store's homepage leaves plans out until staff switch the section on.
        app(Homepage::class)->saveSection('pricing', ['enabled' => true], $this->staff());
        // Real reviews only by default: with none yet, the section is hidden.
        $this->get('/')->assertDontSee('data-test="testimonials"', false);
        $this->assertDatabaseCount('testimonials', 0);
        $this->actingAsStaff($this->staff())->put(route('admin.homepage.sections.update', 'testimonials'), [
            'enabled' => '1', 'show_samples' => '1',
            'texts' => ['public__home__testimonials_samples__organize__quote' => ['en' => 'Fixture sample copy', 'ar' => 'Fixture Arabic sample copy']],
        ])->assertSessionHasNoErrors();

        $this->get('/')->assertSeeInOrder(['data-test="home-pricing"', 'data-test="testimonials"'], false)
            ->assertSee('data-test="testimonial-sample-notice"', false)->assertSee('Illustrative sample')->assertSee('Fixture sample copy');
        $this->withSession(['locale' => 'ar'])->get('/')->assertSee('Fixture Arabic sample copy');
        $this->put(route('admin.homepage.sections.update', 'testimonials'), ['enabled' => '1', 'show_samples' => '0'])->assertSessionHasNoErrors();
        $this->assertFalse(app(Homepage::class)->section('testimonials')['show_samples']);
        $this->get('/')->assertDontSee('data-test="testimonials"', false);
    }

    public function test_public_plans_follow_journey_tools_and_the_pricing_copy_and_visibility_are_editable(): void
    {
        // A store's homepage leaves plans out until staff switch the section on.
        app(Homepage::class)->saveSection('pricing', ['enabled' => true], $this->staff());
        $this->get('/')->assertSeeInOrder(['data-test="journey-tools"', 'data-test="home-pricing"'], false);
        $this->actingAsStaff($this->staff())->put(route('admin.homepage.sections.update', 'pricing'), [
            'enabled' => '1', 'texts' => ['public__home__pricing_title' => ['en' => 'Fixture pricing heading', 'ar' => 'Fixture Arabic pricing heading']],
        ])->assertSessionHasNoErrors();

        $this->assertSame('Fixture pricing heading', app(Homepage::class)->section('pricing')['texts']['public__home__pricing_title']['en']);
        $this->get('/')->assertSee('Fixture pricing heading');
        $this->withSession(['locale' => 'ar'])->get('/')->assertSee('Fixture Arabic pricing heading');
        $this->put(route('admin.homepage.sections.update', 'pricing'), ['enabled' => '0'])->assertSessionHasNoErrors();
        $this->get('/')->assertDontSee('data-test="home-pricing"', false);
    }

    public function test_journey_tools_replace_steps_and_their_new_copy_and_visibility_are_editable(): void
    {
        $this->get('/')->assertSee('data-test="journey-tools"', false)
            ->assertSeeInOrder(['journey-tool-tasks', 'journey-tool-assistant', 'journey-tool-community', 'journey-tool-notifications', 'journey-tool-billing', 'journey-tool-extension', 'journey-tool-languages', 'journey-tool-security'], false);
        $this->actingAsStaff($this->staff())->put(route('admin.homepage.sections.update', 'steps'), [
            'enabled' => '1', 'texts' => [
                'public__home__steps_tools_title' => ['en' => 'Fixture tools heading', 'ar' => 'Fixture Arabic tools heading'],
                'public__home__steps_tools__assistant__body' => ['en' => 'Fixture assistant description'],
            ],
        ])->assertSessionHasNoErrors();

        $this->assertSame('Fixture assistant description', app(Homepage::class)->section('steps')['texts']['public__home__steps_tools__assistant__body']['en']);
        $this->get('/')->assertSee('Fixture tools heading')->assertSee('Fixture assistant description');
        $this->withSession(['locale' => 'ar'])->get('/')->assertSee('Fixture Arabic tools heading');
        $this->put(route('admin.homepage.sections.update', 'steps'), ['enabled' => '0'])->assertSessionHasNoErrors();
        $this->get('/')->assertDontSee('data-test="journey-tools"', false);
    }

    public function test_stats_controls_keep_live_numbers_and_only_show_selected_metrics(): void
    {
        $this->actingAsStaff($this->staff())->put(route('admin.homepage.sections.update', 'stats'), [
            'enabled' => '1', 'animate' => '0', 'metrics' => ['members'],
            'texts' => ['public__home__stats__members' => ['en' => 'Fixture count label']],
        ])->assertSessionHasNoErrors();
        $this->get('/')->assertSee('Fixture count label')->assertDontSee('data-count=', false);
        $this->assertSame(['members'], app(Homepage::class)->section('stats')['metrics']);
    }

    /** @return array<string, array{string, array<string, mixed>, string}> */
    public static function invalidSections(): array
    {
        return [
            'bad visibility' => ['community', ['enabled' => 'yes'], 'enabled'],
            'unsafe banner link' => ['banner', ['enabled' => 1, 'banner_en_url' => 'javascript:alert(1)'], 'banner_en_url'],
            'external scheme-relative banner link' => ['banner', ['enabled' => 1, 'banner_ar_url' => '//example.test'], 'banner_ar_url'],
            'bad sample visibility' => ['testimonials', ['enabled' => 1, 'show_samples' => 'yes'], 'show_samples'],
            'unknown copy key' => ['community', ['enabled' => 1, 'texts' => ['unlisted' => ['en' => 'bad']]], 'texts'],
            'unknown metric' => ['stats', ['enabled' => 1, 'animate' => 1, 'metrics' => ['invented']], 'metrics.0'],
        ];
    }

    #[DataProvider('invalidSections')]
    public function test_invalid_section_settings_are_refused(string $section, array $values, string $error): void
    {
        $this->actingAsStaff($this->staff())->put(route('admin.homepage.sections.update', $section), $values)->assertSessionHasErrors($error);
        $this->assertDatabaseMissing('settings', ['key' => 'homepage']);
    }

    public function test_homepage_settings_require_branding_permission(): void
    {
        $this->get(route('admin.homepage.edit'))->assertRedirect(route('login'));
        $this->actingAsStaff($this->staff('support'))->get(route('admin.homepage.edit'))->assertForbidden();
        $this->put(route('admin.homepage.sections.update', 'community'), ['enabled' => 0])->assertForbidden();
        $this->assertDatabaseMissing('settings', ['key' => 'homepage']);
    }

    public function test_the_closing_section_takes_a_background_picture_kept_until_removed(): void
    {
        Storage::fake('media');
        $this->actingAsStaff($this->staff())->put(route('admin.homepage.sections.update', 'final'), [
            'enabled' => '1', 'background' => UploadedFile::fake()->image('closing.jpg', 1600, 800), 'overlay' => 40,
        ])->assertSessionHasNoErrors();
        $background = app(Homepage::class)->finalBackground();
        $this->assertSame([1600, 800, 40], [$background['width'], $background['height'], $background['overlay']]);
        $this->get('/')->assertSee('data-test="final-background-image"', false)->assertSee($background['url'], false)->assertSee('opacity: 0.4', false);
        $this->get($background['url'])->assertOk();

        // Saving the texts again keeps the picture; removing it takes it away.
        $this->put(route('admin.homepage.sections.update', 'final'), ['enabled' => '1', 'overlay' => 40])->assertSessionHasNoErrors();
        $this->assertSame($background['file'], app(Homepage::class)->finalBackground()['file']);
        $this->put(route('admin.homepage.sections.update', 'final'), ['enabled' => '1', 'remove_background' => '1'])->assertSessionHasNoErrors();
        $this->assertNull(app(Homepage::class)->finalBackground());
        Storage::disk('media')->assertMissing('homepage/final/'.$background['file']);
        $this->get('/')->assertDontSee('data-test="final-background-image"', false);
    }

    public function test_each_statistic_shows_the_live_count_a_set_number_or_both_added(): void
    {
        $this->actingAsStaff($this->staff())->put(route('admin.homepage.sections.update', 'stats'), [
            'enabled' => '1', 'animate' => '0', 'metrics' => ['members', 'plans'],
            'figures' => ['members' => ['mode' => 'fixed', 'value' => 12500], 'plans' => ['mode' => 'boost', 'value' => 10]],
        ])->assertSessionHasNoErrors();

        $homepage = app(Homepage::class);
        $this->assertSame(12500, $homepage->statValue('members', 3));
        $this->assertSame(13, $homepage->statValue('plans', 3));
        $this->assertSame(7, $homepage->statValue('threads', 7), 'the live count until set');
        $this->get('/')->assertSee(Number::format(12500, locale: 'en'));
    }
}
