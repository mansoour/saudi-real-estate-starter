<?php

namespace App\Localization;

use Illuminate\Contracts\Translation\Loader;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\File;

/**
 * What can be translated (English source keys per group) and what each locale
 * currently shows (language files plus the live publication).
 */
class TranslationInventory
{
    public function __construct(private readonly Loader $loader, private readonly TranslationAliases $aliases) {}

    /**
     * @return list<string>
     */
    public function groups(): array
    {
        return collect(File::files(lang_path(config('app.fallback_locale'))))
            ->filter(fn ($file) => $file->getExtension() === 'php')
            ->map(fn ($file) => $file->getFilenameWithoutExtension())
            ->sort()
            ->values()
            ->all();
    }

    /**
     * English source strings for a group, as dotted key => text.
     *
     * @return array<string, string>
     */
    public function source(string $group): array
    {
        $ignored = config('saas.localization.check_ignore', []);

        return array_filter(
            $this->strings(config('app.fallback_locale'), $group),
            fn (string $key) => ! in_array("{$group}.{$key}", $ignored, true) && ! $this->aliases->isAlias("{$group}.{$key}"),
            ARRAY_FILTER_USE_KEY,
        );
    }

    /**
     * What the locale currently shows for a group (without English fallback).
     *
     * @return array<string, string>
     */
    public function effective(string $locale, string $group): array
    {
        return $this->strings($locale, $group);
    }

    public function isClientGroup(string $group): bool
    {
        return in_array($group, config('saas.localization.client_groups'), true);
    }

    /**
     * @return array{total: int, translated: int, percent: int}
     */
    public function completion(string $locale): array
    {
        $total = 0;
        $translated = 0;

        foreach ($this->groups() as $group) {
            $source = $this->source($group);
            $effective = $this->effective($locale, $group);
            $total += count($source);
            $translated += count(array_filter(
                array_keys($source),
                fn (string $key) => isset($effective[$key]) && trim($effective[$key]) !== '',
            ));
        }

        return ['total' => $total, 'translated' => $translated, 'percent' => $total === 0 ? 100 : (int) floor($translated * 100 / $total)];
    }

    /**
     * @return array<string, string>
     */
    private function strings(string $locale, string $group): array
    {
        return array_filter(Arr::dot($this->loader->load($locale, $group, '*')), 'is_string');
    }
}
