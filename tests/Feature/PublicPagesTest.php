<?php

namespace Tests\Feature;

use App\Branding\Branding;
use App\Branding\Homepage;
use App\Branding\Styling;
use App\Localization\MissingTranslationRecorder;
use App\Models\Faq;
use App\Models\Page;
use App\Models\Project;
use App\Models\Property;
use App\Models\Testimonial;
use App\Models\User;
use App\Notifications\MemberNotification;
use App\Settings\SettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\ActsAsStaff;
use Tests\TestCase;

class PublicPagesTest extends TestCase
{
    use ActsAsStaff, RefreshDatabase;

    /**
     * @return array<string, array{string}>
     */
    public static function publicPages(): array
    {
        return array_map(fn (string $route) => [$route], array_combine(
            $routes = ['home', 'about', 'help', 'contact', 'privacy', 'terms', 'cookies', 'refunds', 'blog.index'],
            $routes,
        ));
    }

    #[DataProvider('publicPages')]
    public function test_each_public_page_is_complete_and_accessible_in_both_languages(string $route): void
    {
        foreach (['en' => 'ltr', 'ar' => 'rtl'] as $locale => $direction) {
            $html = $this->withSession(['locale' => $locale])->get(route($route))->assertOk()->getContent();

            $this->assertStringContainsString("<html lang=\"{$locale}\" dir=\"{$direction}\">", $html);
            $this->assertSame(1, substr_count($html, '<h1'), "{$route} ({$locale}) needs exactly one h1");
            $this->assertStringContainsString('href="#main"', $html);
            $this->assertStringContainsString('<main id="main"', $html);
            $this->assertStringContainsString(route('privacy'), $html);
            $this->assertStringContainsString(route('terms'), $html);
        }

        app(MissingTranslationRecorder::class)->flush();
        $this->assertDatabaseCount('missing_translations', 0);
    }

    public function test_the_home_page_follows_the_design_and_the_other_sections_wait_to_be_switched_on(): void
    {
        Property::factory()->create(['title' => ['en' => 'Fixture featured villa'], 'is_featured' => true]);
        Property::factory()->create(['title' => ['en' => 'Fixture Jeddah flat'], 'city' => 'jeddah', 'district' => 'al_shati']);
        Property::factory()->draft()->create(['title' => ['en' => 'Fixture draft house']]);
        Testimonial::query()->create(['author_name' => 'Fixture Buyer', 'author_title' => ['en' => 'Bought in Riyadh'], 'quote' => ['en' => 'Fixture review of the office.'], 'rating' => 5,
            'status' => 'approved', 'is_published' => true, 'consent_confirmed' => true, 'on_home' => true]);
        Project::query()->create(['slug' => 'fixture-plan', 'kind' => 'land', 'title' => ['en' => 'Fixture Horizon Plan'], 'status' => 'published', 'published_at' => now()]);
        Project::query()->create(['slug' => 'fixture-draft-plan', 'kind' => 'land', 'title' => ['en' => 'Fixture Draft Plan'], 'status' => 'draft']);

        // The opening with the search, about, services, projects, featured properties, cities, reviews: in that order.
        $page = $this->get('/')->assertOk()
            ->assertDontSee('data-test="hero"', false)
            ->assertSee('data-test="home-search"', false)->assertSee('action="'.route('properties.index').'"', false)
            ->assertSee('name="min_price"', false)->assertSee(__('public.home.search.price_over', ['min' => '5,000,000']))
            ->assertSee('Fixture featured villa')->assertSee('Fixture Jeddah flat')->assertDontSee('Fixture draft house')
            ->assertSee('Fixture Horizon Plan')->assertDontSee('Fixture Draft Plan')->assertSee(route('projects.index'), false)
            ->assertSee('data-test="home-service-sale"', false)->assertSee(route('cities.show', 'jeddah'), false)->assertSee('data-test="home-hero-dots"', false)
            // The figures beside About: years and deals as staff set them, counting up; no licence number until one is set.
            ->assertSee('data-test="home-stat-years"', false)->assertSee('data-count="12"', false)->assertSee('data-count="480"', false)->assertSee(__('public.home.stats.properties'))
            ->assertDontSee('data-test="home-stat-cities"', false)->assertDontSee('data-test="home-stat-fal"', false)
            ->assertSeeInOrder(['data-test="home-intro"', 'data-test="home-about"', 'data-test="home-stats"', 'data-test="home-services"', 'data-test="home-projects"', 'data-test="home-properties"', 'data-test="home-cities"', 'data-test="testimonials"'], false)
            ->getContent();
        $this->assertLessThan(strpos($page, 'Fixture Jeddah flat'), strpos($page, 'Fixture featured villa'), 'featured first');

        // A hidden page still leaves the other services; staff choose the figures.
        $staff = $this->staff();
        $this->actingAsStaff($staff)->put(route('admin.homepage.sections.update', 'stats'), ['enabled' => '1', 'animate' => '1', 'metrics' => ['properties', 'cities'], 'figures' => ['properties' => ['mode' => 'live']]])->assertSessionHasNoErrors();
        app(SettingsService::class)->update(['pages.hidden' => ['valuation']], $staff);
        Cache::flush();
        $this->get('/')->assertSee('data-test="home-service-listing"', false)->assertDontSee('data-test="home-service-valuation"', false)->assertDontSee(route('requests.valuation'), false)
            ->assertSee(route('cities.show', 'jeddah'), false)->assertSee(__('public.home.stats.cities'));

        // Staff can switch the projects off.
        $this->put(route('admin.homepage.sections.update', 'projects'), ['enabled' => '0'])->assertSessionHasNoErrors();
        Cache::flush();
        $this->get('/')->assertDontSee('data-test="home-projects"', false)->assertSee('data-test="home-properties"', false);

        // With no listings the property sections are not shown.
        Property::query()->delete();
        Cache::flush();
        $this->get('/')->assertDontSee('data-test="home-properties"', false)->assertDontSee('data-test="home-cities"', false);
    }

    public function test_pages_carry_their_illustrated_banner_and_sign_in_pages_their_picture(): void
    {
        foreach (['contact' => 'contact', 'help' => 'help', 'requests.wanted' => 'request-property', 'requests.valuation' => 'valuation-request', 'privacy' => 'privacy', 'cookies' => 'cookies'] as $route => $banner) {
            $this->get(route($route))->assertOk()->assertSee('data-test="page-banner"', false)->assertSee(asset('images/banners/'.$banner.'.webp'), false);
        }
        $this->get(route('cities.index'))->assertDontSee('data-test="page-banner"', false);
        $this->get('/login')->assertSee(asset('images/auth/sign-in.webp'), false);
        $this->get('/register')->assertSee(asset('images/auth/sign-up.webp'), false);
    }

    public function test_pages_fetch_their_first_screen_fonts_at_once_and_draw_with_the_font_stylesheet(): void
    {
        $styling = app(Styling::class);
        $this->assertCount(3, $styling->preloadFontFiles('ar'));
        $this->assertNotEmpty($styling->preloadFontFiles('en'));

        $english = $this->get('/')->assertSee('<link rel="stylesheet" href="'.asset('fonts/fonts.css').'">', false)->getContent();
        foreach ($styling->preloadFontFiles('en') as $file) {
            $this->assertStringContainsString('rel="preload" as="font" type="font/woff2" href="'.asset($file).'"', $english);
        }
        $arabic = $this->withSession(['locale' => 'ar'])->get('/')->getContent();
        foreach ($styling->preloadFontFiles('ar') as $file) {
            $this->assertStringContainsString('href="'.asset($file).'"', $arabic);
        }
    }

    public function test_a_new_visitor_gets_one_live_card_after_the_minutes_staff_set(): void
    {
        $staff = $this->staff();
        // Even with the other cards off, the first card for new visitors stays on its own.
        app(SettingsService::class)->update(['engagement.activity_cards' => false, 'engagement.activity_samples' => false], $staff);
        $this->get('/')->assertSee('data-test="activity-card"', false)->assertSee('data-first="120000"', false)->assertDontSee('data-test="welcome-card"', false);
        $this->getJson(route('live.activity'))->assertOk()->assertJsonPath('data', [])->assertJsonStructure(['samples' => ['texts', 'names']]);

        app(SettingsService::class)->update(['engagement.first_card_minutes' => 5], $staff);
        $this->get('/')->assertSee('data-first="300000"', false);

        app(SettingsService::class)->update(['engagement.first_card' => false], $staff);
        $this->get('/')->assertDontSee('data-test="activity-card"', false);
        $this->getJson(route('live.activity'))->assertNotFound();
    }

    public function test_bisha_leads_the_cities_english_pages_use_the_english_logo_and_the_footer_offers_the_newsletter(): void
    {
        $this->get(route('cities.index'))->assertOk()->assertSeeInOrder(['data-test="city-card-bisha"', 'data-test="city-card-riyadh"'], false)
            ->assertSee(asset('images/cities/bisha.webp'), false);
        $this->get('/')->assertSee(asset('images/brand/full-color-en.svg'), false)->assertSee(asset('images/brand/full-reverse-en.svg'), false)
            ->assertSee('data-test="site-footer"', false)->assertSee(route('newsletter.show'), false)
            ->assertSeeInOrder([asset('images/home/hero.webp'), asset('images/home/hero-3.webp'), asset('images/home/hero-5.webp')], false);
        $this->withSession(['locale' => 'ar'])->get('/')->assertSee(asset('images/brand/full-color.svg'), false)->assertDontSee('full-color-en.svg', false);
    }

    public function test_the_fal_licence_shows_in_the_footer_about_contact_and_on_properties_once_set(): void
    {
        $property = Property::factory()->create();
        $this->get('/')->assertDontSee('data-test="fal-licence"', false);

        $staff = $this->staff();
        $this->actingAsStaff($staff)->put(route('admin.settings.update'), ['contact_fal_licence' => 'not-a-number'])->assertSessionHasErrors();
        app(SettingsService::class)->update(['contact.fal_licence' => '1200012345'], $staff);
        auth()->logout();

        foreach (['/', route('about'), route('contact')] as $url) {
            $this->get($url)->assertSee('1200012345');
        }
        $this->get('/')->assertSee('data-test="fal-licence"', false)->assertSee('data-test="home-stat-fal"', false)->assertSee(__('public.home.about_fal'));
        $this->get($property->url())->assertSee('data-test="property-fal-licence"', false)->assertSee('1200012345');
    }

    public function test_staff_set_the_opening_and_about_pictures_and_a_tour_video(): void
    {
        Storage::fake('media');
        $staff = $this->staff();
        // Until staff upload their own, the pictures shipped with the site show: the opening's three slides in turn.
        $this->get('/')->assertSeeInOrder([asset('images/home/hero-1.webp'), asset('images/home/hero-2.webp'), asset('images/home/hero.webp')], false)
            ->assertSee(asset('images/home/about.webp'), false)->assertDontSee('data-test="home-tour"', false);

        $this->actingAsStaff($staff)->put(route('admin.homepage.sections.update', 'hero'), ['enabled' => '1', 'video_url' => 'not a video'])->assertSessionHasErrors('video_url');
        $this->put(route('admin.homepage.sections.update', 'hero'), [
            'enabled' => '1', 'image' => UploadedFile::fake()->image('villa.jpg', 1600, 900), 'video_url' => 'https://youtu.be/dQw4w9WgXcQ', 'mirror' => '1',
        ])->assertSessionHasNoErrors();
        $this->put(route('admin.homepage.sections.update', 'about'), ['enabled' => '1', 'image' => UploadedFile::fake()->image('room.jpg', 1200, 900)])->assertSessionHasNoErrors();

        $hero = app(Homepage::class)->image('hero');
        $this->assertTrue($hero['uploaded']);
        $this->get('/')->assertSee($hero['url'], false)->assertSee(app(Homepage::class)->image('about')['url'], false)
            ->assertDontSee(asset('images/home/hero.webp'), false)->assertSee('data-hero-video="dQw4w9WgXcQ"', false);
        $this->get($hero['url'])->assertOk();

        // Each slide can be replaced on its own, and its picture is served like the main one.
        $this->put(route('admin.homepage.sections.update', 'hero'), ['enabled' => '1', 'slide_2' => UploadedFile::fake()->image('street.jpg', 1600, 900), 'mirror' => '1'])->assertSessionHasNoErrors();
        $slide = app(Homepage::class)->image('hero', 'slide_2');
        $this->assertTrue($slide['uploaded']);
        $this->assertTrue(app(Homepage::class)->image('hero')['uploaded'], 'the main picture is kept');
        $this->get('/')->assertSeeInOrder([asset('images/home/hero-1.webp'), $slide['url'], $hero['url']], false);
        $this->get($slide['url'])->assertOk();
        $this->put(route('admin.homepage.sections.update', 'hero'), ['enabled' => '1', 'remove_slide_2' => '1', 'mirror' => '1'])->assertSessionHasNoErrors();
        Storage::disk('media')->assertMissing('homepage/hero/'.$slide['file']);
        $this->get($slide['url'])->assertNotFound();

        // Removing it brings back the shipped picture; the flip on English pages is the staff's choice.
        $this->assertStringContainsString('ltr:-scale-x-100', $this->get('/')->getContent());
        $this->put(route('admin.homepage.sections.update', 'hero'), ['enabled' => '1', 'remove_image' => '1', 'mirror' => '0'])->assertSessionHasNoErrors();
        $this->assertFalse(app(Homepage::class)->image('hero')['uploaded']);
        Storage::disk('media')->assertMissing('homepage/hero/'.$hero['file']);
        $this->get('/')->assertSee(asset('images/home/hero.webp'), false)->assertDontSee('ltr:-scale-x-100', false);
    }

    public function test_legal_pages_show_every_section_and_a_draft_notice_only_when_marked_as_drafts(): void
    {
        // The policies ship final: no draft notice unless marked as drafts again.
        $this->assertFalse(config('saas.legal.draft'));

        foreach (['privacy', 'terms', 'refunds', 'cookies'] as $document) {
            $response = $this->withSession(['locale' => 'ar'])->get(route($document))->assertOk()
                ->assertDontSee('data-test="draft-notice"', false);

            foreach (array_keys(__("legal.{$document}.sections", [], 'en')) as $section) {
                $response->assertSee('id="'.$section.'"', false)->assertSee(__("legal.{$document}.sections.{$section}.title", [], 'ar'));
            }
        }

        config(['saas.legal.draft' => true]);
        $this->get(route('terms'))->assertSee('data-test="draft-notice"', false);
    }

    public function test_registration_links_to_the_terms_and_privacy_notice(): void
    {
        $this->get(route('register'))->assertOk()
            ->assertSee(__('auth.register.agreement'))
            ->assertSee(route('terms'))
            ->assertSee(route('privacy'));
    }

    public function test_a_missing_page_shows_the_sites_own_not_found_page(): void
    {
        $this->get('/fixture-page-that-does-not-exist')->assertNotFound()
            ->assertSee('data-test="error-404"', false)
            ->assertSee(__('ui.error_pages.404.title'))
            ->assertSee(route('contact'), false);
    }

    public function test_staff_can_change_the_not_found_page_in_both_languages(): void
    {
        Page::query()->create(['slug' => 'not-found', 'title' => ['en' => 'Fixture lost page', 'ar' => 'Fixture Arabic lost page'], 'body' => ['en' => 'Fixture help text.', 'ar' => 'Fixture Arabic help text.'], 'is_published' => true]);

        $this->get('/fixture-missing')->assertNotFound()->assertSee('Fixture lost page')->assertSee('Fixture help text.')->assertSee(route('contact'), false);
        $this->withSession(['locale' => 'ar'])->get('/fixture-missing')->assertNotFound()->assertSee('Fixture Arabic lost page')->assertSee('lang="ar"', false);
        $this->getJson('/api/v1/fixture-missing')->assertNotFound()->assertJsonPath('error.code', 'not_found');
    }

    public function test_every_page_has_a_sharp_share_picture_for_social_media(): void
    {
        $this->get(route('about'))->assertOk()
            ->assertSee('<meta property="og:image" content="'.asset('images/share/share.png').'">', false)
            ->assertSee('<meta property="og:image:width" content="1200">', false)
            ->assertSee('<meta name="twitter:card" content="summary_large_image">', false)
            ->assertSee('rel="apple-touch-icon"', false);
    }

    public function test_every_footer_credits_the_developer(): void
    {
        $this->get(route('about'))->assertOk()
            ->assertSee('data-test="footer-credit"', false)
            ->assertSee('href="https://mansoour.com"', false)
            ->assertSee('>Mansoour</a>', false);
    }

    public function test_emails_end_with_the_notice_the_policies_and_the_copyright(): void
    {
        $user = User::factory()->create();
        $html = (string) (new MemberNotification('announcement', ['title' => 'Fixture title', 'body' => 'Fixture body']))->toMail($user)->render();

        $this->assertStringContainsString(e(__('ui.mail.rights', ['year' => date('Y'), 'brand' => app(Branding::class)->name()])), $html);
        $this->assertStringContainsString(route('privacy'), $html);
        $this->assertStringContainsString(route('terms'), $html);
    }

    public function test_about_us_introduces_the_office_and_includes_how_it_works(): void
    {
        $this->get(route('about'))->assertOk()
            ->assertSee('data-test="about-hero"', false)
            ->assertSee('data-test="about-stats"', false)
            ->assertSee('id="how-it-works"', false)
            ->assertSee('data-test="about-steps"', false)
            ->assertSee(__('public.about.steps.visit.title'))
            ->assertSee('data-test="about-services"', false)
            ->assertSee(__('public.about.services.valuation.title'))
            ->assertSee('href="'.route('properties.index').'"', false)
            ->assertSee('"@type":"AboutPage"', false);

        // The common questions from Admin > FAQs, numbered.
        Faq::query()->create(['question' => ['en' => 'Fixture question?', 'ar' => 'سؤال؟'], 'answer' => ['en' => 'Fixture answer.', 'ar' => 'جواب.'], 'is_published' => true, 'sort_order' => 1]);
        $this->get(route('about'))->assertSee('data-test="about-faq"', false)->assertSee('Fixture question?');

        // The old "How it works" address keeps its links and search ranking.
        $this->get('/how-it-works')->assertStatus(301)->assertRedirect('/about#how-it-works');
    }
}
