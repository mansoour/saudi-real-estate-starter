<?php

namespace Tests\Feature;

use App\Models\BlogCategory;
use App\Models\Post;
use App\Models\User;
use App\Settings\SettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SeoTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function blogPost(string $locale, string $slug, array $overrides = []): Post
    {
        return Post::query()->create([
            'locale' => $locale, 'category_id' => BlogCategory::query()->value('id'), 'slug' => $slug,
            'title' => 'Fixture Post '.$slug, 'body' => 'Fixture body.',
            'status' => 'published', 'published_at' => now()->subDay(),
            ...$overrides,
        ]);
    }

    public function test_a_page_opened_in_another_language_shows_it_with_its_own_address_for_search_engines(): void
    {
        // English is the main language here: Arabic has its own address.
        $this->get('/about?lang=ar')
            ->assertOk()
            ->assertSee('<html lang="ar" dir="rtl">', false)
            ->assertSee('<link rel="canonical" href="'.url('/about').'?lang=ar">', false)
            ->assertSee('<link rel="alternate" hreflang="en" href="'.url('/about').'">', false)
            ->assertSee('<link rel="alternate" hreflang="x-default" href="'.url('/about').'">', false);

        // The language is kept for the rest of the visit.
        $this->get('/about')->assertSee('<html lang="ar" dir="rtl">', false);
    }

    public function test_an_unknown_language_in_the_address_is_ignored(): void
    {
        $this->get('/about?lang=xx')->assertOk()->assertSee('<html lang="en" dir="ltr">', false)
            ->assertSee('<link rel="canonical" href="'.url('/about').'">', false);
    }

    public function test_the_sitemap_lists_pages_in_each_language_and_only_published_posts(): void
    {
        $arabic = $this->blogPost('ar', 'fixture-arabic');
        $this->blogPost('en', 'fixture-english', ['translation_of_id' => $arabic->id]);
        $this->blogPost('en', 'fixture-draft', ['status' => 'draft']);

        $xml = $this->get('/sitemap.xml')->assertOk()->assertHeader('Content-Type', 'application/xml; charset=UTF-8')->getContent();

        $this->assertStringContainsString('<loc>'.url('/about').'</loc>', $xml);
        $this->assertStringContainsString('<loc>'.url('/about').'?lang=ar</loc>', $xml);
        $this->assertStringContainsString('<loc>'.$arabic->url().'</loc>', $xml);
        $this->assertStringContainsString('hreflang="en" href="'.route('blog.show', 'fixture-english').'"', $xml);
        $this->assertStringNotContainsString('fixture-draft', $xml);
    }

    public function test_the_home_page_tells_search_engines_the_site_name_description_and_logo(): void
    {
        $this->get('/')->assertOk()
            // The placeholder wording by default, with the configured name.
            ->assertSee('<title>'.e(__('public.home.title')).' · Real Estate</title>', false)
            ->assertSee('<meta name="description" content="'.e(__('public.home.meta_description')).'">', false)
            ->assertSee('"@type":"WebSite","name":"Real Estate"', false)
            ->assertSee('"logo":"'.asset('icons/icon-512.png').'"', false)
            ->assertSee('<link rel="icon" type="image/png" sizes="48x48" href="'.asset('icons/icon-48.png').'">', false);

        // Staff choose the wording (Admin → Settings → Search engines).
        app(SettingsService::class)->update([
            'search.site_name' => ['en' => 'Real Estate Workspace'],
            'search.home_title' => ['en' => 'Plan your week'],
            'search.home_description' => ['en' => 'Fixture description of the site for search results, long enough to be a real description of it.'],
        ], User::factory()->create());

        $this->get('/')->assertOk()
            ->assertSee('<title>Plan your week · Real Estate</title>', false)
            ->assertSee('content="Fixture description of the site for search results, long enough to be a real description of it."', false)
            ->assertSee('"name":"Real Estate Workspace"', false)
            ->assertSee('<meta property="og:site_name" content="Real Estate Workspace">', false);
        $this->assertGreaterThan(0, filesize(public_path('favicon.ico')), 'the default favicon is not empty');
    }

    public function test_robots_points_to_the_sitemap_and_keeps_crawlers_out_of_private_areas(): void
    {
        $this->get('/robots.txt')->assertOk()
            ->assertSee('Sitemap: '.route('sitemap'))
            ->assertSee('Disallow: /admin')
            ->assertSee('Disallow: /api/')
            ->assertSee('Disallow: /cdn-cgi/')
            ->assertSee('Disallow: /live/');
    }
}
