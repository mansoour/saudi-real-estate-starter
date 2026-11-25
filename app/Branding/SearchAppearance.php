<?php

namespace App\Branding;

use App\Settings\SettingsService;

/**
 * How the site appears in search results (Admin → Settings → Search engines): the site name
 * search engines show above results, another name people search for, and the home page's
 * title and description. Empty settings fall back to the brand name and the built-in text.
 */
class SearchAppearance
{
    public function __construct(private readonly SettingsService $settings, private readonly Branding $branding) {}

    public function siteName(?string $locale = null): string
    {
        return $this->setting('search.site_name', $locale) ?? $this->branding->name($locale);
    }

    /** The name in the other language unless one is set. */
    public function alternateName(?string $locale = null): ?string
    {
        $locale ??= app()->getLocale();
        $other = $locale === 'ar' ? 'en' : 'ar';
        $alternate = $this->setting('search.alternate_name', $locale)
            ?? (array_filter($this->branding->all()['name'])[$other] ?? Branding::configuredName($other));

        return $alternate !== $this->siteName($locale) ? $alternate : null;
    }

    public function homeTitle(?string $locale = null): string
    {
        return $this->setting('search.home_title', $locale) ?? __('public.home.title', [], $locale);
    }

    public function homeDescription(?string $locale = null): string
    {
        return $this->setting('search.home_description', $locale) ?? __('public.home.meta_description', [], $locale);
    }

    /**
     * The home page's structured data: the website (its name in results) and the
     * organisation behind it (its logo).
     *
     * @return list<array<string, mixed>>
     */
    public function structuredData(?string $locale = null): array
    {
        $locale ??= app()->getLocale();

        return [
            array_filter([
                '@context' => 'https://schema.org',
                '@type' => 'WebSite',
                'name' => $this->siteName($locale),
                'alternateName' => $this->alternateName($locale),
                'url' => url('/'),
                'inLanguage' => $locale,
                'description' => $this->homeDescription($locale),
            ]),
            [
                '@context' => 'https://schema.org',
                '@type' => 'Organization',
                'name' => $this->siteName($locale),
                'url' => url('/'),
                'logo' => asset('icons/icon-512.png'),
            ],
        ];
    }

    private function setting(string $key, ?string $locale): ?string
    {
        $value = ((array) $this->settings->get($key))[$locale ?? app()->getLocale()] ?? null;

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}
