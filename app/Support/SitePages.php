<?php

namespace App\Support;

use App\Models\Page;
use App\Settings\SettingsService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

/**
 * Every page of the site as staff manage it under Admin → Pages: its address, where its
 * wording is edited (Localization), whether it can have a custom version, and whether it
 * can be hidden.
 *
 * Custom versions (a page edited in administration with the page's key as its address):
 *   replace  the whole page is the custom page (content pages: about, help, the legal pages…)
 *   text     the custom title, intro and text replace the page's own wording, while its live
 *            parts (plans, lists, forms) stay
 *   homepage the home page is customised in Admin → Home page
 *   null     not customisable (sign-in, checkout and the account pages work as they are)
 *
 * Hidden pages answer "not found" to visitors (staff who manage pages still see them) and
 * leave the menu, the footer and the sitemap. Pages payments, sign-in and the law need
 * cannot be hidden.
 */
class SitePages
{
    /**
     * key => [route name (null: no address), Localization key prefix, custom version, can be hidden, routes it covers when hidden].
     *
     * @var array<string, array{0: string|null, 1: string, 2: string|null, 3: bool, 4: list<string>}>
     */
    public const PAGES = [
        'home' => ['home', 'public.home.', 'homepage', false, []],
        'shop' => ['shop.index', 'store.shop.', 'text', true, ['shop.*', 'cart.*', 'store.checkout*', 'wishlist.*']],
        'about' => ['about', 'public.about.', 'replace', true, ['about', 'how-it-works']],
        'pricing' => ['pricing', 'public.pricing.', 'text', false, []],
        'chrome-extension' => ['extension', 'public.extension.', 'text', true, ['extension']],
        'reviews' => ['reviews.index', 'public.reviews.', 'text', true, ['reviews.*']],
        'blog' => ['blog.index', 'blog.', 'text', true, ['blog.*']],
        'community' => ['community.index', 'community.', 'text', true, ['community.*']],
        'help' => ['help', 'public.help.', 'replace', true, ['help']],
        'contact' => ['contact', 'public.contact.', 'text', false, []],
        'newsletter' => ['newsletter.show', 'public.newsletter.', 'text', true, ['newsletter.show', 'newsletter.subscribe']],
        'partners' => ['partners.show', 'partners.', 'text', true, ['partners.show', 'partners.apply']],
        'privacy' => ['privacy', 'legal.privacy.', 'replace', false, []],
        'terms' => ['terms', 'legal.terms.', 'replace', false, []],
        'refunds' => ['refunds', 'legal.refunds.', 'replace', false, []],
        'cookies' => ['cookies', 'legal.cookies.', 'replace', false, []],
        'not-found' => [null, 'ui.error_pages.', 'replace', false, []],
        'extra-uses' => ['packs.index', 'billing.packs.', null, false, []],
        'checkout' => ['pricing', 'billing.checkout.', null, false, []],
        'sign-in' => ['login', 'auth.', null, false, []],
        'billing' => ['billing.index', 'billing.index.', null, false, []],
        'usage' => ['usage.index', 'billing.usage.', null, false, []],
    ];

    /** @var array<string, Page|null> */
    private array $custom = [];

    public function __construct(private readonly SettingsService $settings) {}

    /** @return list<string> Pages that can be hidden. */
    public static function hideable(): array
    {
        return array_keys(array_filter(self::PAGES, fn (array $page) => $page[3]));
    }

    /** @return list<string> Pages with a custom version of the given kind ('replace' or 'text'), or of any kind. */
    public static function customisable(?string $kind = null): array
    {
        return array_keys(array_filter(self::PAGES, fn (array $page) => $kind === null ? in_array($page[2], ['replace', 'text'], true) : $page[2] === $kind));
    }

    /** Whether the community is on: switched on in Settings > Community and not hidden under Pages. */
    public function communityOn(): bool
    {
        return ! $this->isHidden('community');
    }

    public function isHidden(string $key): bool
    {
        return in_array($key, $this->hiddenKeys(), true);
    }

    /**
     * Pages whose links leave the site: those hidden under Admin > Pages, the shop while it is
     * switched off in Store > Settings, the blog while it is
     * switched off in Settings > Blog, and the community while it is switched off in Settings >
     * Community (its own middleware answers "not found" then, letting moderators in).
     *
     * @return list<string>
     */
    private function hiddenKeys(): array
    {
        $hidden = (array) $this->settings->get('pages.hidden');
        if (! $this->settings->get('store.enabled')) {
            $hidden[] = 'shop';
        }
        if (! $this->settings->get('blog.enabled')) {
            $hidden[] = 'blog';
        }
        if (! $this->settings->get('community.enabled')) {
            $hidden[] = 'community';
        }

        return array_values(array_unique($hidden));
    }

    /** @return list<string> Keys of every page that is off now: hidden under Pages, or switched off in Settings. */
    public function offPages(): array
    {
        return $this->hiddenKeys();
    }

    /** The page's address, or null when it has none or is hidden. */
    public function url(string $key): ?string
    {
        $route = self::PAGES[$key][0] ?? null;

        return $route && ! $this->isHidden($key) && Route::has($route) ? route($route) : null;
    }

    /** The hidden page this request is for, if any. */
    public function hiddenFor(Request $request): ?string
    {
        $route = $request->route()?->getName();
        if ($route === null) {
            return null;
        }

        // The community has its own middleware (moderators may still open it).
        foreach (array_diff($this->hiddenKeys(), ['community']) as $key) {
            if ($request->routeIs(...(self::PAGES[$key][4] ?? []))) {
                return $key;
            }
        }

        return null;
    }

    /** Whether a link to this route leads to a hidden page (footer and other built-in links). */
    public function routeIsHidden(string $route): bool
    {
        foreach ($this->hiddenKeys() as $key) {
            if (Str::is(self::PAGES[$key][4] ?? [], $route)) {
                return true;
            }
        }

        return false;
    }

    /** @return list<string> Paths of hidden pages ("/blog"); everything under them is hidden too. */
    public function hiddenPaths(): array
    {
        return array_values(array_filter(array_map(
            fn (string $key) => ($route = self::PAGES[$key][0] ?? null) && Route::has($route) ? '/'.trim((string) parse_url(route($route), PHP_URL_PATH), '/') : null,
            $this->hiddenKeys(),
        )));
    }

    /** The published custom version of a page whose text it replaces (live parts kept). */
    public function custom(string $key): ?Page
    {
        if (! array_key_exists($key, $this->custom)) {
            $this->custom[$key] = (self::PAGES[$key][2] ?? null) === 'text'
                ? rescue(fn () => Page::query()->published()->where('slug', $key)->first(), null, false)
                : null;
        }

        return $this->custom[$key];
    }

    /** The page's title: its custom version's, else the built-in one. */
    public function title(string $key, string $builtIn): string
    {
        return $this->custom($key)?->localized('title') ?: $builtIn;
    }
}
