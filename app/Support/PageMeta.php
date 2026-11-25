<?php

namespace App\Support;

use App\Branding\Branding;
use Illuminate\Support\Str;

/**
 * What a page says about itself to search engines when it does not push its own meta tags:
 * the page heading's intro becomes its description (the first one set wins). Kept on the
 * current request, so it never carries over to another page.
 */
class PageMeta
{
    private const ATTRIBUTE = 'saas.page_description';

    public function describe(?string $text): void
    {
        $text = Str::of(strip_tags((string) $text))->squish()->toString();

        if ($text !== '' && ! request()->attributes->has(self::ATTRIBUTE)) {
            request()->attributes->set(self::ATTRIBUTE, Str::limit($text, 160, '…', preserveWords: true));
        }
    }

    public function description(): ?string
    {
        return request()->attributes->get(self::ATTRIBUTE);
    }

    /** Search engines show about 70 characters of a title, the site's name included. */
    public const TITLE_LENGTH = 70;

    /**
     * The first of the given titles that fits search results with " · {site name}" after it,
     * else the last one cut at a word.
     */
    public function title(string ...$candidates): string
    {
        $room = self::TITLE_LENGTH - mb_strlen(' · '.app(Branding::class)->name());
        foreach ($candidates as $candidate) {
            if (mb_strlen($candidate) <= $room) {
                return $candidate;
            }
        }

        return Str::limit((string) end($candidates), $room - 1, '…', preserveWords: true);
    }
}
