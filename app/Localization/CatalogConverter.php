<?php

namespace App\Localization;

/**
 * Converts Laravel translation strings to vue-i18n message syntax.
 *
 * - `:name` placeholders become `{name}`.
 * - Characters vue-i18n treats as syntax ({ } @ $ |) are escaped as literals.
 * - Plural strings (`one|other`, CLDR form order) become `one | other`; the client
 *   selects forms with Intl.PluralRules, which matches Laravel for en and ar.
 *
 * Constructs vue-i18n cannot express (interval plurals like `{0} none|[1,*] some`,
 * case-transforming placeholders like `:Name`) are reported as problems so the
 * catalog check fails instead of shipping a silently different message.
 */
class CatalogConverter
{
    private const PLACEHOLDER = '/:([A-Za-z_][A-Za-z0-9_]*)/';

    private const INTERVAL_PREFIX = '/^\s*[\{\[][-?\d|*,.]*[\}\]]/';

    /** @var list<string> */
    private array $problems = [];

    /**
     * @param  array<string, mixed>  $tree
     * @return array<string, mixed>
     */
    public function convert(array $tree, string $path = ''): array
    {
        $converted = [];

        foreach ($tree as $key => $value) {
            $keyPath = $path === '' ? (string) $key : $path.'.'.$key;

            if (is_array($value)) {
                // Empty groups would serialize as JSON [] rather than an object; they carry no messages.
                if (($children = $this->convert($value, $keyPath)) !== []) {
                    $converted[$key] = $children;
                }
            } elseif (is_string($value)) {
                $converted[$key] = $this->convertString($value, $keyPath);
            }
        }

        return $converted;
    }

    public function convertString(string $message, string $path = ''): string
    {
        if (! str_contains($message, '|')) {
            return $this->convertText($message, $path);
        }

        $forms = array_map(function (string $segment) use ($path) {
            if (preg_match(self::INTERVAL_PREFIX, $segment)) {
                $this->problems[] = "{$path}: interval plural syntax is not supported in client catalogs";
                $segment = (string) preg_replace(self::INTERVAL_PREFIX, '', $segment);
            }

            return $this->convertText(trim($segment), $path);
        }, explode('|', $message));

        return implode(' | ', $forms);
    }

    /**
     * Lower-cased placeholder names used in a Laravel string.
     *
     * @return list<string>
     */
    public static function placeholders(string $message): array
    {
        preg_match_all(self::PLACEHOLDER, $message, $matches);

        $names = array_unique(array_map('strtolower', $matches[1]));
        sort($names);

        return $names;
    }

    /**
     * @return list<string>
     */
    public function problems(): array
    {
        return $this->problems;
    }

    private function convertText(string $text, string $path): string
    {
        return (string) preg_replace_callback('/:([A-Za-z_][A-Za-z0-9_]*)|[{}@$|]/', function (array $match) use ($path) {
            if (isset($match[1]) && $match[1] !== '') {
                $name = $match[1];

                if ($name !== strtolower($name)) {
                    $this->problems[] = "{$path}: case-transforming placeholder :{$name} is not supported in client catalogs";
                }

                return '{'.strtolower($name).'}';
            }

            return "{'".$match[0]."'}";
        }, $text);
    }
}
