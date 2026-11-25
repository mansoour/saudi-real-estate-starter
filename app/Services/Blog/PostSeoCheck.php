<?php

namespace App\Services\Blog;

use App\Branding\Branding;
use App\Models\Post;

/**
 * The search checklist shown while editing a post: is the focus keyword where search
 * engines look for it (title, meta title and description, address, opening, a heading),
 * are the lengths right, and does the post have enough depth, questions and links.
 */
class PostSeoCheck
{
    public const MIN_WORDS = 600;

    /**
     * @return list<array{key: string, ok: bool, params: array<string, int|string>}>
     */
    public function run(Post $post): array
    {
        $keyword = $this->normalize((string) $post->focus_keyword);
        $body = (string) $post->body;
        // The text as readers see it: tags removed and entities decoded ("A&amp;M" reads "A&M").
        $text = html_entity_decode(strip_tags($post->bodyHtml()->toHtml()), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $plainBody = $this->normalize($text);
        $seoTitle = $post->seoTitle();
        // As the browser tab and search results show it: with the site name after it.
        $fullTitle = $seoTitle.' · '.app(Branding::class)->name($post->locale);
        $description = (string) $post->meta_description;
        $words = Post::wordCount($body);
        $headings = preg_match_all('/^#{2,3}\s+(.+)$/mu', $body, $headingMatches);
        $intro = $this->normalize(implode(' ', array_slice(preg_split('/\s+/u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [], 0, 120)));
        $missingKeywords = collect($post->keywords ?? [])->filter(fn (string $word) => ! str_contains($plainBody, $this->normalize($word)))->values();
        $has = fn (string $text) => $keyword !== '' && str_contains($this->normalize($text), $keyword);

        $checks = [
            ['keyword_set', $keyword !== '', []],
            ['keyword_in_title', $has((string) $post->title), []],
            ['keyword_starts_title', $keyword !== '' && str_starts_with($this->normalize((string) $post->title), $keyword), []],
            ['keyword_in_meta_title', $has($seoTitle), []],
            ['keyword_in_description', $has($description), []],
            ['keyword_in_slug', $keyword !== '' && str_contains((string) $post->slug, Post::slugFrom((string) $post->focus_keyword)), []],
            ['keyword_in_intro', $keyword !== '' && str_contains($intro, $keyword), []],
            ['keyword_in_heading', collect($headingMatches[1] ?? [])->contains(fn (string $heading) => $has($heading)), []],
            ['keyword_repeated', $keyword !== '' && substr_count($plainBody, $keyword) >= 3, ['count' => $keyword === '' ? 0 : substr_count($plainBody, $keyword)]],
            ['secondary_keywords', $missingKeywords->isEmpty(), ['missing' => $missingKeywords->implode('، ')]],
            ['title_length', mb_strlen($fullTitle) >= 30 && mb_strlen($fullTitle) <= 65, ['length' => mb_strlen($fullTitle)]],
            ['description_length', mb_strlen($description) >= 110 && mb_strlen($description) <= 160, ['length' => mb_strlen($description)]],
            ['body_length', $words >= self::MIN_WORDS, ['words' => $words, 'min' => self::MIN_WORDS]],
            ['headings', $headings >= 3, ['count' => $headings]],
            ['internal_links', preg_match('#\]\((/|'.preg_quote(rtrim((string) config('app.url'), '/'), '#').')#', $body) === 1, []],
            ['faq', count($post->faq ?? []) >= 3, ['count' => count($post->faq ?? [])]],
            ['cover', $post->cover_path !== null && filled($post->cover_alt), []],
        ];

        return array_map(fn (array $check) => ['key' => $check[0], 'ok' => $check[1], 'params' => $check[2]], $checks);
    }

    /**
     * Lower case, one space, and the Arabic letter forms people type interchangeably
     * (أ إ آ → ا, ى → ي, ة → ه) so "الجامعة" matches "الجامعه".
     */
    public function normalize(string $text): string
    {
        $text = mb_strtolower(str($text)->squish()->toString());

        return strtr($text, ['أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ى' => 'ي', 'ة' => 'ه']);
    }
}
