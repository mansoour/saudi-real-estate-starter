<?php

namespace App\Support;

/**
 * Structured page copy (FAQ entries, legal sections) is defined by the English source
 * file; pages iterate its keys and translate each leaf, so every language follows the
 * same order and missing translations fall back per string.
 */
final class CopyKeys
{
    /**
     * @return list<string>
     */
    public static function of(string $key): array
    {
        $group = trans($key, [], config('app.fallback_locale'));

        return is_array($group) ? array_map('strval', array_keys($group)) : [];
    }
}
