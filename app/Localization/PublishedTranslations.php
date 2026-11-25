<?php

namespace App\Localization;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * The live (highest-version) publication per locale, cached as a plain array and
 * invalidated whenever a new version is published.
 */
class PublishedTranslations
{
    /** @var array<string, array{version: int, lines: array<string, array<string, string>>}> */
    private array $memory = [];

    private bool $ignored = false;

    /**
     * From now on only the language files apply (used when writing the bundled catalogs,
     * which must not carry one installation's published edits).
     */
    public function ignore(): void
    {
        $this->ignored = true;
        $this->memory = [];
    }

    /**
     * @return array{version: int, lines: array<string, array<string, string>>}
     */
    public function live(string $locale): array
    {
        if ($this->ignored) {
            return ['version' => 0, 'lines' => []];
        }

        return $this->memory[$locale] ??= Cache::rememberForever($this->cacheKey($locale), fn () => $this->load($locale));
    }

    /**
     * @return array<string, string> dotted key => value
     */
    public function group(string $locale, string $group): array
    {
        return $this->live($locale)['lines'][$group] ?? [];
    }

    public function version(string $locale): int
    {
        return $this->live($locale)['version'];
    }

    public function flush(string $locale): void
    {
        unset($this->memory[$locale]);
        Cache::forget($this->cacheKey($locale));
    }

    private function cacheKey(string $locale): string
    {
        return 'saas.translations.published.v1.'.$locale;
    }

    /**
     * @return array{version: int, lines: array<string, array<string, string>>}
     */
    private function load(string $locale): array
    {
        try {
            $row = DB::table('translation_publications')
                ->where('locale', $locale)
                ->orderByDesc('version')
                ->first(['version', 'lines']);
        } catch (Throwable) {
            // Table not migrated yet: the language files alone apply.
            return ['version' => 0, 'lines' => []];
        }

        return $row === null
            ? ['version' => 0, 'lines' => []]
            : ['version' => (int) $row->version, 'lines' => json_decode($row->lines, true) ?: []];
    }
}
