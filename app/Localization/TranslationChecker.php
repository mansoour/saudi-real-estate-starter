<?php

namespace App\Localization;

use Illuminate\Contracts\Translation\Loader;
use Illuminate\Support\Arr;

/**
 * Compares every active locale against the English source catalogs using the same
 * rules as the admin editor: missing keys, placeholder mismatches, plural form counts,
 * and vue-i18n compatibility for client groups. Includes published admin overrides.
 */
class TranslationChecker
{
    public function __construct(
        private readonly Loader $loader,
        private readonly LocaleRegistry $locales,
        private readonly CatalogService $catalogs,
        private readonly TranslationInventory $inventory,
        private readonly TranslationRules $rules,
    ) {}

    /**
     * @return list<string>
     */
    public function problems(): array
    {
        $source = config('app.fallback_locale');
        $problems = [];

        foreach ($this->locales->codes() as $locale) {
            foreach ($this->catalogs->problems($locale) as $problem) {
                $problems[] = "[{$locale}] {$problem}";
            }

            if ($locale === $source) {
                continue;
            }

            foreach ($this->inventory->groups() as $group) {
                $translated = Arr::dot($this->loader->load($locale, $group, '*'));

                foreach ($this->inventory->source($group) as $key => $english) {
                    $path = "{$group}.{$key}";
                    $value = $translated[$key] ?? null;

                    if (! is_string($value) || trim($value) === '') {
                        $problems[] = "[{$locale}] {$path}: missing translation";

                        continue;
                    }

                    // Client-syntax issues are already reported per catalog above.
                    foreach ($this->rules->problems($english, $value, $this->locales->pluralForms($locale), clientGroup: false) as $code) {
                        $problems[] = "[{$locale}] {$path}: ".match ($code) {
                            'placeholders' => 'placeholders differ from English',
                            'plural_forms' => 'expected '.$this->locales->pluralForms($locale).' plural forms, found '.count(explode('|', $value)),
                            'unexpected_plural' => 'plural forms where English has none',
                            default => $code,
                        };
                    }
                }
            }
        }

        return $problems;
    }
}
