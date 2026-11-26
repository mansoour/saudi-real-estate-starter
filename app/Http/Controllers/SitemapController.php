<?php

namespace App\Http\Controllers;

use App\Localization\LocalizedUrls;
use App\Models\BlogCategory;
use App\Models\ForumCategory;
use App\Models\ForumThread;
use App\Models\Page;
use App\Models\Post;
use App\Models\Product;
use App\Models\StoreBrand;
use App\Models\StoreCategory;
use App\Services\Community\ForumAccess;
use App\Services\Seo\IndexNow;
use App\Settings\SettingsService;
use App\Support\SitePages;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;

/**
 * The public pages for search engines: sitemap.xml (every page in each language, blog
 * posts and community threads guests may read) and robots.txt, which points to it and
 * keeps crawlers out of accounts, administration and the API.
 */
class SitemapController extends Controller
{
    private const CACHE_KEY = 'seo.sitemap';

    public function __construct(private readonly LocalizedUrls $urls) {}

    public function sitemap(): Response
    {
        $xml = Cache::remember(self::CACHE_KEY, now()->addHour(), fn (): string => $this->build());

        return response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8', 'Cache-Control' => 'public, max-age=3600']);
    }

    public function robots(): Response
    {
        $lines = [
            'User-agent: *',
            'Disallow: /admin',
            'Disallow: /api/',
            'Disallow: /account',
            'Disallow: /cart',
            'Disallow: /orders/',
            'Disallow: /downloads/',
            'Disallow: /notifications',
            'Disallow: /billing',
            'Disallow: /usage',
            'Disallow: /partners/dashboard',
            'Disallow: /community/new',
            'Disallow: /community/search',
            'Disallow: /newsletter/',
            // Cloudflare's own addresses (its email protection link), never pages of the site.
            'Disallow: /cdn-cgi/',
            // The visit counter's background calls (heartbeat, journey steps, activity cards), never pages.
            'Disallow: /live/',
            '',
            'Sitemap: '.route('sitemap'),
        ];

        return response(implode("\n", $lines)."\n", 200, ['Content-Type' => 'text/plain; charset=UTF-8', 'Cache-Control' => 'public, max-age=3600']);
    }

    /** The IndexNow key, proving that lists of new pages come from this site (App\Services\Seo\IndexNow). */
    public function indexNowKey(IndexNow $indexNow): Response
    {
        return response($indexNow->key(), 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    private function build(): string
    {
        $entries = [];

        // Pages shown in every language: one entry per language, each listing the others.
        foreach ($this->pages() as [$url, $modified]) {
            $alternates = $this->urls->alternates($url);
            foreach ($alternates as $address) {
                $entries[] = ['loc' => $address, 'lastmod' => $modified, 'alternates' => $alternates];
            }
        }

        // Blog posts have one language each; a translation is listed as the other language.
        Post::query()->published()->with('translation', 'original')->orderByDesc('published_at')
            ->each(function (Post $post) use (&$entries): void {
                $other = $post->translation ?? $post->original;
                $alternates = $other?->isPublished() ? [$post->locale => $post->url(), $other->locale => $other->url()] : [];
                $entries[] = ['loc' => $post->url(), 'lastmod' => $post->updated_at, 'alternates' => $alternates];
            });

        // Pages hidden under Admin → Pages (and everything under them, such as a hidden blog's posts) are left out.
        $hidden = app(SitePages::class)->hiddenPaths();
        $entries = array_values(array_filter($entries, function (array $entry) use ($hidden): bool {
            $path = '/'.trim((string) parse_url($entry['loc'], PHP_URL_PATH), '/');

            return ! collect($hidden)->contains(fn (string $prefix) => $path === $prefix || str_starts_with($path, $prefix.'/'));
        }));

        return view('seo.sitemap', ['entries' => $entries])->render();
    }

    /**
     * @return list<array{0: string, 1: \DateTimeInterface|null}>
     */
    private function pages(): array
    {
        $pages = [
            [route('home'), null], [route('pricing'), null], [route('extension'), null], [route('about'), null],
            // Not the partner program: it is shared by invitation and kept out of search results.
            [route('contact'), null], [route('reviews.index'), null],
            // The app's public start page (onboarding).
            [route('dashboard', ['path' => 'start']), null],
        ];

        foreach (['help', 'privacy', 'terms', 'refunds', 'cookies'] as $name) {
            $pages[] = [route($name), Page::query()->published()->where('slug', $name)->value('updated_at')];
        }

        Page::query()->published()->whereNotIn('slug', array_keys(SitePages::PAGES))->get(['slug', 'updated_at'])
            ->each(function (Page $page) use (&$pages): void {
                $pages[] = [route('pages.show', $page->slug), $page->updated_at];
            });

        // The shop, its categories and brands, and every product on sale (hidden with the shop when it is off).
        if (Product::query()->visible()->exists()) {
            $pages[] = [route('shop.index'), Product::query()->visible()->max('updated_at')];
            StoreCategory::query()->where('is_active', true)->whereHas('products', fn ($query) => $query->visible())->get(['slug', 'updated_at'])
                ->each(function (StoreCategory $category) use (&$pages): void {
                    $pages[] = [route('shop.category', $category->slug), $category->updated_at];
                });
            StoreBrand::query()->where('is_active', true)->whereHas('products', fn ($query) => $query->visible())->get(['slug', 'updated_at'])
                ->each(function (StoreBrand $brand) use (&$pages): void {
                    $pages[] = [route('shop.brand', $brand->slug), $brand->updated_at];
                });
            Product::query()->visible()->get(['slug', 'updated_at'])->each(function (Product $product) use (&$pages): void {
                $pages[] = [route('shop.product', $product->slug), $product->updated_at];
            });
        }

        if (Post::query()->published()->exists()) {
            $pages[] = [route('blog.index'), null];
            $pages[] = [route('blog.posts'), null];
            $pages[] = [route('blog.categories'), null];
            BlogCategory::query()->whereHas('posts', fn ($query) => $query->published())->get()
                ->each(function (BlogCategory $category) use (&$pages): void {
                    $pages[] = [$category->url(), null];
                });
        }

        if (app(SettingsService::class)->get('community.enabled')) {
            $visible = app(ForumAccess::class)->visibleIds(null);
            $pages[] = [route('community.index'), null];
            ForumCategory::query()->whereKey($visible)->get()->each(function (ForumCategory $category) use (&$pages): void {
                $pages[] = [route('community.categories.show', $category), null];
            });
            ForumThread::query()->whereIn('category_id', $visible)->latest('last_post_at')->limit(5000)->get(['id', 'slug', 'last_post_at', 'updated_at'])
                ->each(function (ForumThread $thread) use (&$pages): void {
                    $pages[] = [$thread->url(), $thread->last_post_at ?? $thread->updated_at];
                });
        }

        return $pages;
    }
}
