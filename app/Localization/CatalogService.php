<?php

namespace App\Localization;

use App\Branding\Branding;
use Illuminate\Contracts\Translation\Loader;
use Throwable;

/**
 * Builds versioned vue-i18n catalogs from the Laravel language files so Blade,
 * Vue, and later the extension and mobile app share one set of keys.
 */
class CatalogService
{
    /** @var array<string, array{locale: string, direction: string, plural_forms: int, version: string, messages: array<string, mixed>, problems: list<string>}> */
    private array $built = [];

    public function __construct(
        private readonly Loader $loader,
        private readonly LocaleRegistry $locales,
    ) {}

    /**
     * @return array{locale: string, direction: string, plural_forms: int, version: string, messages: array<string, mixed>}
     */
    public function catalog(string $locale): array
    {
        $built = $this->build($locale);
        unset($built['problems']);

        return $built;
    }

    public function version(string $locale): string
    {
        return $this->build($locale)['version'];
    }

    /**
     * @return list<string>
     */
    public function problems(string $locale): array
    {
        return $this->build($locale)['problems'];
    }

    /**
     * @return array{locale: string, direction: string, plural_forms: int, version: string, messages: array<string, mixed>, problems: list<string>}
     */
    private function build(string $locale): array
    {
        if (isset($this->built[$locale])) {
            return $this->built[$locale];
        }

        $converter = new CatalogConverter;
        $messages = [];

        foreach (config('saas.localization.client_groups') as $group) {
            $lines = $this->loader->load($locale, $group, '*');

            if ($lines !== []) {
                $messages[$group] = $converter->convert($this->withBrand($lines, $locale), $group);
            }
        }

        return $this->built[$locale] = [
            'locale' => $locale,
            'direction' => $this->locales->direction($locale),
            'plural_forms' => $this->locales->pluralForms($locale),
            'version' => substr(sha1(json_encode($messages, JSON_UNESCAPED_UNICODE)), 0, 12),
            'messages' => $messages,
            'problems' => $converter->problems(),
        ];
    }

    /**
     * Client apps do not know the site's name: `:brand` is written into their catalogs here,
     * as the server's translator does for Blade (Admin -> Branding, else config/saas.php).
     *
     * @param  array<string, mixed>  $lines
     * @return array<string, mixed>
     */
    private function withBrand(array $lines, string $locale): array
    {
        $brand = $this->brandName($locale);
        array_walk_recursive($lines, function (mixed &$line) use ($brand): void {
            if (is_string($line) && stripos($line, ':brand') !== false) {
                $line = str_ireplace(':brand', $brand, $line);
            }
        });

        return $lines;
    }

    private function brandName(string $locale): string
    {
        try {
            return app(Branding::class)->name($locale);
        } catch (Throwable) {
            return (string) (Branding::configuredName($locale) ?? Branding::configuredName('en') ?? config('app.name'));
        }
    }
}
