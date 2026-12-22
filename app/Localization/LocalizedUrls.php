<?php

namespace App\Localization;

use App\Settings\SettingsService;

/**
 * Addresses for each language of a page, for search engines. A page shows in the site's
 * main language at its plain address and in another language with `?lang=<code>`, so
 * each language has its own address to index (canonical and hreflang links, the sitemap).
 */
class LocalizedUrls
{
    public const PARAMETER = 'lang';

    /** Query parameters that change what a page shows, kept on its canonical address. */
    private const KEPT_PARAMETERS = ['page'];

    public function __construct(private readonly LocaleRegistry $locales, private readonly SettingsService $settings) {}

    /**
     * The site's main language (Settings → Appearance), shown at plain addresses: the one chosen
     * when it is on, else English when it is on, else the first language that is on.
     */
    public function defaultLocale(): string
    {
        $chosen = $this->settings->get('appearance.default_locale');
        $fallback = (string) config('app.fallback_locale');

        return match (true) {
            $this->locales->isActive($chosen) => $chosen,
            $this->locales->isActive($fallback) => $fallback,
            default => $this->locales->codes()[0] ?? $fallback,
        };
    }

    /** The address of $url in $locale: without `lang` for the main language, with it otherwise. */
    public function for(string $url, string $locale): string
    {
        $parts = parse_url($url);
        parse_str($parts['query'] ?? '', $query);
        // A signed address (a request's payment page, say) stays as it is: another parameter would
        // break its signature, and the language chosen is kept in the session anyway.
        if (isset($query['signature'])) {
            return $url;
        }
        unset($query[self::PARAMETER]);

        if ($locale !== $this->defaultLocale()) {
            $query[self::PARAMETER] = $locale;
        }

        $base = strtok($url, '?#');
        // The home page: "https://site/?lang=en", not "https://site?lang=en".
        if (! isset($parts['path'])) {
            $base .= '/';
        }

        return $query === [] ? $base : $base.'?'.http_build_query($query);
    }

    /**
     * The page's address in each active language.
     *
     * @return array<string, string>
     */
    public function alternates(string $url): array
    {
        return collect($this->locales->codes())->mapWithKeys(fn (string $code) => [$code => $this->for($url, $code)])->all();
    }

    /** The current page's address, keeping only the parameters that change its content. */
    public function current(): string
    {
        $request = request();
        $query = array_intersect_key($request->query(), array_flip(self::KEPT_PARAMETERS));

        // The first page of a list is the list itself.
        if (($query['page'] ?? null) === '1') {
            unset($query['page']);
        }

        // On the site's own address (APP_URL in production), whichever host or scheme the request used.
        $url = url()->current();

        return $query === [] ? $url : $url.'?'.http_build_query($query);
    }
}
