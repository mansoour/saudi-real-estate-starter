<?php

namespace Tests\Feature;

use App\Branding\Branding;
use App\Localization\MissingTranslationRecorder;
use App\Models\Page;
use App\Models\Property;
use App\Models\User;
use App\Notifications\MemberNotification;
use App\Settings\SettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PublicPagesTest extends TestCase
{
    use RefreshDatabase;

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

    public function test_the_home_page_opens_with_the_property_search_and_shows_listings_services_and_cities(): void
    {
        Property::factory()->create(['title' => ['en' => 'Fixture featured villa'], 'is_featured' => true]);
        Property::factory()->create(['title' => ['en' => 'Fixture Jeddah flat'], 'city' => 'jeddah', 'district' => 'al_shati']);
        Property::factory()->draft()->create(['title' => ['en' => 'Fixture draft house']]);

        $page = $this->get('/')->assertOk()
            ->assertDontSee('data-test="hero"', false)
            ->assertSee('data-test="home-search"', false)->assertSee('action="'.route('properties.index').'"', false)
            ->assertSee('data-test="home-properties"', false)->assertSee('Fixture featured villa')->assertSee('Fixture Jeddah flat')->assertDontSee('Fixture draft house')
            ->assertSee('data-test="home-service-listing"', false)->assertSee(route('requests.valuation'), false)
            ->assertSee('data-test="home-cities"', false)->assertSee(route('properties.index', ['city' => 'jeddah']), false)
            ->assertSee('data-test="home-stats"', false)->assertSee(__('public.home.stats.properties'))
            ->getContent();
        $this->assertLessThan(strpos($page, 'Fixture Jeddah flat'), strpos($page, 'Fixture featured villa'), 'featured first');

        // A hidden page leaves the services; with no listings the property sections are not shown.
        app(SettingsService::class)->update(['pages.hidden' => ['valuation']], User::factory()->create());
        Property::query()->delete();
        Cache::flush();
        $this->get('/')->assertDontSee(route('requests.valuation'), false)->assertSee('data-test="home-service-wanted"', false)
            ->assertDontSee('data-test="home-properties"', false)->assertDontSee('data-test="home-cities"', false);
    }

    public function test_legal_pages_show_every_section_and_a_draft_notice_only_when_marked_as_drafts(): void
    {
        // The placeholder policies ship marked as drafts; reviewed ones are not.
        $this->get(route('terms'))->assertSee('data-test="draft-notice"', false);
        config(['saas.legal.draft' => false]);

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
            ->assertSee(__('public.home.stats.properties'))
            ->assertSee('href="'.route('properties.index').'"', false)
            ->assertSee(__('public.how.limits_title'))
            ->assertSee('"@type":"AboutPage"', false);

        // The old "How it works" address keeps its links and search ranking.
        $this->get('/how-it-works')->assertStatus(301)->assertRedirect('/about#how-it-works');
    }
}
