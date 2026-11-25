<?php

namespace App\Support;

use Illuminate\Support\HtmlString;

/**
 * An AI answer (light Markdown: headings, "- " lists, **bold**) as safe HTML for staff
 * pages. Everything is escaped first; only these few tags are added, and stray asterisks
 * or hashes never show. The app formats it the same way (composables/aiText.ts).
 */
final class AiText
{
    public static function html(string $source): HtmlString
    {
        $html = [];
        $list = null;

        $close = function () use (&$html, &$list) {
            if ($list !== null) {
                $html[] = "</{$list}>";
                $list = null;
            }
        };

        foreach (preg_split('/\R/u', $source) ?: [] as $raw) {
            $line = trim($raw);

            if ($line === '') {
                $close();

                continue;
            }

            if (preg_match('/^(?:[-*•]|(\d+)[.)])\s+(.*)$/u', $line, $match)) {
                $tag = $match[1] !== '' ? 'ol' : 'ul';
                if ($list !== $tag) {
                    $close();
                    $list = $tag;
                    $html[] = $tag === 'ol' ? '<ol class="list-decimal space-y-1 ps-5">' : '<ul class="list-disc space-y-1 ps-5">';
                }
                $html[] = '<li>'.self::inline($match[2]).'</li>';

                continue;
            }

            $close();

            if (preg_match('/^#{1,6}\s+(.*)$/u', $line, $match) || preg_match('/^\*\*(.+?)\*\*:?$/u', $line, $match)) {
                $html[] = '<h3 class="pt-1 font-semibold text-gray-900">'.self::inline(str_replace('**', '', $match[1])).'</h3>';

                continue;
            }

            $html[] = '<p>'.self::inline($line).'</p>';
        }

        $close();

        return new HtmlString(implode("\n", $html));
    }

    private static function inline(string $text): string
    {
        // Markdown links read as "text (address)".
        $text = preg_replace_callback('/\[([^\]]+)\]\(([^)\s]+)\)/u', fn ($m) => $m[1] === $m[2] ? $m[1] : "{$m[1]} ({$m[2]})", $text) ?? $text;
        $escaped = e($text);
        $escaped = preg_replace('/\*\*(.+?)\*\*|__(.+?)__/u', '<strong>$1$2</strong>', $escaped) ?? $escaped;
        $escaped = preg_replace('/(^|\s)[*_]([^*_\n]+)[*_](?=\s|[.,:;!?)]|$)/u', '$1$2', $escaped) ?? $escaped;

        return str_replace('*', '', $escaped);
    }
}
