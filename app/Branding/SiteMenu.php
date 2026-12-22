<?php

namespace App\Branding;

use App\Models\Page;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Support\SitePages;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * The site's main menu (the header on the website and in the app), set in Admin → Pages →
 * Site menu: its items in order, each a site page, the "open the app" button, a page made
 * in administration or any link, with its own name in each
 * language (empty: the built-in name). Items for hidden pages are left out. Until staff save
 * a menu, the built-in one is used.
 */
class SiteMenu
{
    private const SETTING = 'site_menu';

    private const CACHE_KEY = 'saas.site_menu.v1';

    /** Site pages an item can open, with their built-in names. */
    public const PAGES = [
        'home' => 'ui.nav.home', 'sale' => 'ui.nav.sale', 'rent' => 'ui.nav.rent', 'properties' => 'ui.nav.properties', 'projects' => 'ui.nav.projects', 'cities' => 'ui.nav.cities', 'wanted' => 'ui.nav.wanted', 'listing' => 'ui.nav.listing', 'valuation' => 'ui.nav.valuation', 'about' => 'ui.nav.about', 'reviews' => 'ui.nav.reviews',
        'blog' => 'ui.nav.blog', 'help' => 'ui.nav.help', 'contact' => 'ui.nav.contact',
        'newsletter' => 'ui.nav.newsletter', 'partners' => 'ui.nav.partners', 'privacy' => 'ui.nav.privacy',
        'terms' => 'ui.nav.terms', 'refunds' => 'ui.nav.refunds', 'cookies' => 'ui.nav.cookies',
    ];

    /** The button that opens the member app (/app). */
    public const SPECIAL = ['app' => 'ui.nav.open_app'];

    public const MAX_ITEMS = 12;

    public function __construct(private readonly SitePages $pages, private readonly AuditLogger $audit) {}

    /** @return list<array{target: string, url: string, label: array<string, string>, enabled: bool}> */
    public function defaults(): array
    {
        return array_map(fn (string $target) => ['target' => $target, 'url' => '', 'label' => ['ar' => '', 'en' => ''], 'enabled' => true],
            ['page:home', 'page:about', 'page:sale', 'page:rent', 'page:projects', 'page:wanted', 'page:listing', 'page:valuation', 'page:contact']);
    }

    /** @return list<array{target: string, url: string, label: array<string, string>, enabled: bool}> */
    public function stored(): array
    {
        $stored = Cache::rememberForever(self::CACHE_KEY, function (): array {
            $json = DB::table('settings')->where('key', self::SETTING)->value('value');

            return $json ? (json_decode($json, true) ?: []) : [];
        });

        return $stored === [] ? $this->defaults() : $stored;
    }

    public function isCustomised(): bool
    {
        return DB::table('settings')->where('key', self::SETTING)->exists();
    }

    /**
     * The menu as shown: shown items whose page exists and is not hidden, with their name in
     * each language.
     *
     * @param  list<string>  $locales
     * @return list<array{kind: 'link'|'app', key: string, url: string|null, labels: array<string, string>, routes: list<string>, external: bool}>
     */
    public function items(array $locales = ['ar', 'en']): array
    {
        $items = [];

        foreach ($this->stored() as $item) {
            if (! ($item['enabled'] ?? true) || ! ($resolved = $this->resolve($item['target'] ?? '', (string) ($item['url'] ?? '')))) {
                continue;
            }

            $labels = [];
            foreach ($locales as $locale) {
                $labels[$locale] = trim((string) ($item['label'][$locale] ?? '')) ?: $resolved['default']($locale);
            }
            unset($resolved['default']);
            $items[] = [...$resolved, 'labels' => $labels];
        }

        return $items;
    }

    /**
     * @param  list<array{target: string, url?: string|null, label?: array<string, string|null>, enabled?: bool}>  $items
     */
    public function save(array $items, User $by): void
    {
        $clean = array_values(array_map(fn (array $item) => [
            'target' => $item['target'],
            'url' => $item['target'] === 'link' ? trim((string) ($item['url'] ?? '')) : '',
            'label' => ['ar' => trim((string) ($item['label']['ar'] ?? '')), 'en' => trim((string) ($item['label']['en'] ?? ''))],
            'enabled' => (bool) ($item['enabled'] ?? false),
        ], $items));

        DB::table('settings')->updateOrInsert(['key' => self::SETTING], ['value' => json_encode($clean, JSON_UNESCAPED_UNICODE), 'updated_by' => $by->id, 'updated_at' => now(), 'created_at' => now()]);
        Cache::forget(self::CACHE_KEY);
        $this->audit->record('branding.site_menu_saved', metadata: ['items' => count($clean)], actor: $by);
    }

    /** Back to the built-in menu. */
    public function reset(User $by): void
    {
        DB::table('settings')->where('key', self::SETTING)->delete();
        Cache::forget(self::CACHE_KEY);
        $this->audit->record('branding.site_menu_reset', actor: $by);
    }

    /**
     * Every choice for an item's target, for the editor: target => built-in name.
     *
     * @return array<string, string>
     */
    public function targets(): array
    {
        $custom = Page::query()->whereNotIn('slug', [...array_keys(SitePages::PAGES)])->orderBy('slug')->get();

        return [
            ...array_map(fn (string $key) => __($key), self::SPECIAL),
            ...array_combine(array_map(fn (string $page) => "page:{$page}", array_keys(self::PAGES)), array_map(fn (string $key) => __($key), self::PAGES)),
            ...$custom->mapWithKeys(fn (Page $page) => ["custom:{$page->slug}" => $page->localized('title') ?: $page->slug])->all(),
            'link' => __('admin.pages.menu.link'),
        ];
    }

    /** Whether a target is one the editor offers (a page made in administration must still exist). */
    public function validTarget(string $target): bool
    {
        return isset(self::SPECIAL[$target]) || $target === 'link'
            || (str_starts_with($target, 'page:') && isset(self::PAGES[substr($target, 5)]))
            || (str_starts_with($target, 'custom:') && Page::query()->where('slug', substr($target, 7))->exists());
    }

    /**
     * @return array{kind: 'link'|'app', key: string, url: string|null, routes: list<string>, external: bool, default: callable(string): string}|null
     */
    private function resolve(string $target, string $url): ?array
    {
        $name = fn (string $key) => fn (string $locale) => __($key, [], $locale);

        if ($target === 'app') {
            return ['kind' => 'app', 'key' => 'app', 'url' => route('dashboard'), 'routes' => [], 'external' => false, 'default' => $name(self::SPECIAL['app'])];
        }

        if (str_starts_with($target, 'page:') && isset(self::PAGES[$key = substr($target, 5)])) {
            $href = $this->pages->url($key);

            return $href === null ? null
                : ['kind' => 'link', 'key' => $key, 'url' => $href, 'routes' => SitePages::PAGES[$key][4] ?: [SitePages::PAGES[$key][0]], 'external' => false, 'default' => $name(self::PAGES[$key])];
        }

        if (str_starts_with($target, 'custom:')) {
            $page = Page::query()->published()->where('slug', substr($target, 7))->first();

            return $page === null ? null
                : ['kind' => 'link', 'key' => $target, 'url' => $page->url(), 'routes' => [], 'external' => false, 'default' => fn (string $locale) => (string) ($page->localized('title', $locale) ?: $page->slug)];
        }

        if ($target === 'link' && Footer::validLink($url)) {
            return ['kind' => 'link', 'key' => 'link:'.md5($url), 'url' => str_starts_with($url, '/') ? url($url) : $url, 'routes' => [], 'external' => ! str_starts_with($url, '/'), 'default' => fn () => $url];
        }

        return null;
    }
}
