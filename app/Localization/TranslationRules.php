<?php

namespace App\Localization;

/**
 * Checks one translated string against its English source. Shared by the admin
 * editor (before a draft is saved or published) and `translations:check`.
 * Returns problem codes; `admin.translations.problems.{code}` holds their text.
 */
class TranslationRules
{
    /**
     * @return list<string>
     */
    public function problems(string $english, string $translated, int $pluralForms, bool $clientGroup): array
    {
        if (trim($translated) === '') {
            return ['empty'];
        }

        $problems = [];

        if (CatalogConverter::placeholders($english) !== CatalogConverter::placeholders($translated)) {
            $problems[] = 'placeholders';
        }

        if (str_contains($english, '|')) {
            if (count(explode('|', $translated)) !== $pluralForms) {
                $problems[] = 'plural_forms';
            }
        } elseif (str_contains($translated, '|')) {
            $problems[] = 'unexpected_plural';
        }

        if ($clientGroup) {
            $converter = new CatalogConverter;
            $converter->convertString($translated);

            if ($converter->problems() !== []) {
                $problems[] = 'client_syntax';
            }
        }

        return $problems;
    }
}
