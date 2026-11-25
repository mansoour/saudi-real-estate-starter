<?php

namespace App\Services\Knowledge;

use App\Models\Faq;
use App\Models\KnowledgeNote;
use App\Models\KnowledgeQuestion;
use App\Models\Post;
use Illuminate\Support\Str;

/**
 * What each source of the knowledge base says, as chunks (ADR-016): one natural piece each (one
 * common question, a section of a blog post, a staff note, a verified answer), in Arabic and
 * English when both exist, each with its page. Prices and plans are left out: the assistants
 * read them live.
 */
class KnowledgeSources
{
    /** Longest chunk, in characters: long texts are cut at paragraph or sentence ends. */
    private const MAX = 1400;

    /**
     * Every key of a kind of source that should be in the knowledge base now.
     *
     * @return list<string>
     */
    public function keys(string $type): array
    {
        return array_map('strval', match ($type) {
            'faq' => Faq::query()->where('is_published', true)->pluck('id')->all(),
            'post' => Post::query()->published()->pluck('id')->all(),
            'note' => KnowledgeNote::query()->current()->pluck('id')->all(),
            'answer' => KnowledgeQuestion::query()->where('status', KnowledgeQuestion::VERIFIED)->pluck('id')->all(),
            default => [],
        });
    }

    /**
     * The chunks of one source; none when it is gone, hidden or not published.
     *
     * @return list<array{position: int, locale: string, title: string, body: string, url: string|null}>
     */
    public function chunks(string $type, string $key): array
    {
        $pieces = match ($type) {
            'faq' => $this->faq((int) $key),
            'post' => $this->post((int) $key),
            'note' => $this->note((int) $key),
            'answer' => $this->answer((int) $key),
            default => [],
        };

        // Numbered per language, so a chunk keeps its place when the text changes.
        $positions = [];
        $chunks = [];
        foreach ($pieces as [$locale, $title, $body, $url]) {
            foreach ($this->split(self::clean($body)) as $part) {
                if ($part === '') {
                    continue;
                }
                $chunks[] = ['position' => $positions[$locale] = ($positions[$locale] ?? -1) + 1, 'locale' => $locale, 'title' => Str::limit(self::clean($title), 250), 'body' => $part, 'url' => $url];
            }
        }

        return $chunks;
    }

    /** @return list<array{0: string, 1: string, 2: string, 3: string|null}> */
    /** @return list<array{0: string, 1: string, 2: string, 3: string|null}> */
    private function faq(int $id): array
    {
        $faq = Faq::query()->where('is_published', true)->find($id);
        if (! $faq) {
            return [];
        }

        $url = route('help');

        $pieces = [];
        foreach (['ar', 'en'] as $locale) {
            $question = ($faq->question[$locale] ?? null);
            $answer = ($faq->answer[$locale] ?? null);
            if (filled($question) && filled($answer)) {
                $pieces[] = [$locale, $question, $answer, $url];
            }
        }

        return $pieces;
    }

    /** @return list<array{0: string, 1: string, 2: string, 3: string|null}> */
    /** @return list<array{0: string, 1: string, 2: string, 3: string|null}> */
    private function post(int $id): array
    {
        $post = Post::query()->published()->find($id);
        if (! $post) {
            return [];
        }

        // One piece per section of the article (its headings), each under the post's title.
        $pieces = [];
        foreach (preg_split('/^(?=#{1,4}\s)/mu', (string) $post->body) as $section) {
            $heading = preg_match('/^#{1,4}\s*(.+)$/mu', $section, $match) ? trim($match[1]) : null;
            $text = preg_replace('/^#{1,4}\s*.+$/mu', '', $section, 1);
            if (trim((string) $text) !== '') {
                $pieces[] = [$post->locale, trim($post->title.($heading ? ' — '.$heading : '')), $text, $post->url()];
            }
        }

        return $pieces ?: [[$post->locale, $post->title, $post->seoDescription(), $post->url()]];
    }

    /** @return list<array{0: string, 1: string, 2: string, 3: string|null}> */
    /** @return list<array{0: string, 1: string, 2: string, 3: string|null}> */
    private function note(int $id): array
    {
        $note = KnowledgeNote::query()->current()->find($id);
        if (! $note) {
            return [];
        }

        return array_values(array_filter([
            ['ar', $note->title_ar, $note->body_ar, null],
            filled($note->body_en) ? ['en', $note->title_en ?: $note->title_ar, $note->body_en, null] : null,
        ]));
    }

    /** @return list<array{0: string, 1: string, 2: string, 3: string|null}> */
    private function answer(int $id): array
    {
        $question = KnowledgeQuestion::query()->where('status', KnowledgeQuestion::VERIFIED)->find($id);
        if (! $question) {
            return [];
        }

        return array_values(array_filter([
            filled($question->answer_ar) ? ['ar', $question->question, $question->answer_ar, null] : null,
            filled($question->answer_en) ? ['en', $question->question, $question->answer_en, null] : null,
        ]));
    }

    /** Text without HTML or Markdown marks, with tidy lines. */
    public static function clean(?string $text): string
    {
        $text = strip_tags(str_replace(['<br>', '<br/>', '<br />', '</p>', '</li>'], "\n", (string) $text));
        $text = preg_replace(['/\*\*(.+?)\*\*/u', '/\[(.+?)\]\((.+?)\)/u', '/^\s*[*+]\s+/mu', '/[ \t]+/u'], ['$1', '$1 ($2)', '- ', ' '], $text);

        return trim(preg_replace("/\n{3,}/u", "\n\n", html_entity_decode((string) $text, ENT_QUOTES)));
    }

    /**
     * Pieces of at most MAX characters, cut between paragraphs, else between sentences.
     *
     * @return list<string>
     */
    private function split(string $text): array
    {
        if (mb_strlen($text) <= self::MAX) {
            return [$text];
        }

        $parts = [];
        $current = '';
        foreach (preg_split('/(?<=\n)|(?<=[.!?؟])\s+/u', $text) as $piece) {
            if ($current !== '' && mb_strlen($current) + mb_strlen($piece) > self::MAX) {
                $parts[] = trim($current);
                $current = '';
            }
            $current .= ($current === '' || str_ends_with($current, "\n") ? '' : ' ').$piece;
        }
        $parts[] = trim($current);

        return array_values(array_filter($parts, fn (string $part) => $part !== ''));
    }
}
