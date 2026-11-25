<?php

namespace App\Services\Blog;

use App\Branding\Branding;
use App\Localization\LocalizedUrls;
use App\Models\BlogCategory;
use App\Models\BlogIdea;
use App\Models\Faq;
use App\Models\ForumThread;
use App\Models\KnowledgeQuestion;
use App\Models\Plan;
use App\Models\Post;
use App\Services\Ai\GeminiClient;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Writes a whole blog article for an article idea, in the site's main language and then in
 * the other one: Gemini writes the title, sections and common questions from what the site
 * holds about the topic (its plans, its common questions, the answer or thread the idea came
 * from); the site adds links to its own pages and the section. The articles are drafts until
 * staff schedule them.
 */
class IdeaArticleWriter
{
    public const SOURCE = 'idea';

    private const RULES = <<<'TEXT'
        You write one blog article for SITE, an online service described in FACTS. Write in
        LANGUAGE only, for the service's customers and the people who might become customers.

        Rules — follow them exactly:
        1. Facts about SITE itself (its plans, prices, features, limits and policies): use only
           FACTS. Never add, guess or contradict them. When something is not in FACTS, say
           readers can ask support; never invent prices, figures, dates or features.
        2. General, widely known knowledge about the topic is allowed, stated plainly and
           without exaggeration.
        3. Section bodies are plain text: paragraphs separated by a blank line; lists only as
           lines that start with "- ". No headings inside bodies, no tables, no links, no emojis,
           no HTML. Use **bold** only for names.
        4. Be useful and balanced: what it is, who it suits, the steps, what to check and common
           mistakes. No marketing language, no first person. Mention SITE once, naturally, in
           the last section.
        5. Choose a focus keyword people search for (2 to 5 words). The title starts with it;
           use it letter for letter in the first sentence, in one heading, and at least 3 times
           across the sections.
        6. The sections together are 750 to 1,100 words: depth, not repetition.
        7. NOTES from staff, when given, guide the angle; they never override rule 1. FEEDBACK,
           when given, lists what the previous answer missed: fix all of it.

        Return JSON with exactly these keys:
        - "title": 35 to 55 characters, starting with the focus keyword.
        - "focus_keyword": the focus keyword.
        - "keywords": 3 to 5 related phrases people search for, each used letter for letter at
          least once in the sections.
        - "meta_description": 120 to 155 characters, containing the focus keyword.
        - "excerpt": one or two sentences (up to 250 characters).
        - "sections": 5 to 7 objects {"heading", "body"}; the first is the introduction and its
          heading is "". Each body is 2 to 4 paragraphs or a list.
        - "faq": 3 to 6 objects {"question", "answer"}; questions people really ask, answers of
          1 to 3 sentences that respect rule 1.
        TEXT;

    public function __construct(
        private readonly GeminiClient $ai,
        private readonly LocalizedUrls $urls,
        private readonly Branding $branding,
    ) {}

    public function available(): bool
    {
        return $this->ai->configured();
    }

    /**
     * Writes (or writes again, while still drafts) the idea's articles and marks it drafted;
     * false, with the reason on the idea, when AI is off or gave no usable answer.
     */
    public function write(BlogIdea $idea): bool
    {
        return $this->writeOriginal($idea) && $this->writeTranslation($idea->refresh());
    }

    /** The article in the main language, first (the queue writes the translation next, on its own). */
    public function writeOriginal(BlogIdea $idea): bool
    {
        if ($idea->post?->status === 'published') {
            return $this->fail($idea, 'published');
        }
        if (! $this->available()) {
            return $this->fail($idea, 'ai_off');
        }

        $locale = self::mainLocale();
        $facts = $this->facts($idea);
        $article = $this->compose($idea, $locale, $facts);
        if ($article === null) {
            return $this->fail($idea, 'no_answer');
        }
        $post = $this->save($idea, $locale, $article, hash('sha256', (string) json_encode($facts)), null);
        $idea->update(['post_id' => $post->id]);

        return true;
    }

    /** The article in the other language; the idea is then drafted. */
    public function writeTranslation(BlogIdea $idea): bool
    {
        $post = $idea->post;
        if ($post === null || ! $this->available()) {
            return $this->fail($idea, 'ai_off');
        }

        $locale = self::otherLocale($post->locale);
        $facts = $this->facts($idea);
        $article = $this->compose($idea, $locale, $facts);
        if ($article === null) {
            return $this->fail($idea, 'no_answer');
        }
        DB::transaction(function () use ($idea, $post, $article, $facts, $locale) {
            $this->save($idea, $locale, $article, hash('sha256', (string) json_encode($facts)), $post->id);
            $idea->update(['status' => 'drafted', 'error' => null]);
        });

        return true;
    }

    /** The language articles are written in first: the site's main language. */
    public static function mainLocale(): string
    {
        $locale = (string) config('saas.default_locale', 'en');

        return in_array($locale, Post::LOCALES, true) ? $locale : Post::LOCALES[0];
    }

    /** The other blog language. */
    public static function otherLocale(string $locale): string
    {
        return collect(Post::LOCALES)->first(fn (string $other) => $other !== $locale) ?? $locale;
    }

    /**
     * What the site holds about the topic: its name, plans and common questions, and the
     * answer or thread the idea came from.
     *
     * @return array<string, mixed>
     */
    public function facts(BlogIdea $idea): array
    {
        $source = $idea->source;
        $locale = self::mainLocale();

        $more = match (true) {
            $source instanceof KnowledgeQuestion => array_filter([
                'question' => $source->question,
                'answer' => ['ar' => $source->answer_ar ?: null, 'en' => $source->answer_en ?: null, 'latest' => $source->last_answer],
                'answer_checked_by_staff' => $source->status === KnowledgeQuestion::VERIFIED,
                'note' => $source->status === KnowledgeQuestion::VERIFIED ? null : 'The answer was not checked by staff: use it only as a hint and state no fact about the site from it.',
            ]),
            $source instanceof ForumThread => [
                'community_thread' => $source->title,
                'replies' => $source->posts()->oldest()->take(8)->pluck('body')->map(fn ($body) => mb_substr(strip_tags((string) $body), 0, 600))->all(),
                'note' => 'Replies are from community members: use them for the questions people have, not as facts about the site.',
            ],
            default => [],
        };

        return array_filter([
            'site' => $this->branding->name($locale),
            'topic' => $idea->label,
            'plans' => Plan::query()->ordered()->where('is_public', true)->get()->map(fn (Plan $plan) => array_filter([
                'name' => $plan->localized('name', $locale),
                'prices' => $plan->offeredPrices(),
                'currency' => $plan->currency,
            ]))->values()->all(),
            'common_questions' => Faq::query()->shown()->take(12)->get()
                ->map(fn (Faq $faq) => ['question' => $faq->localized('question', $locale), 'answer' => $faq->localized('answer', $locale)])->all(),
            ...$more,
        ], fn ($value) => $value !== null && $value !== '' && $value !== []);
    }

    /**
     * @param  array<string, mixed>  $facts
     * @return array<string, mixed>|null
     */
    private function compose(BlogIdea $idea, string $locale, array $facts): ?array
    {
        // The blog's search checklist: an article that misses part of it is asked for once more,
        // with what it missed, and the better of the two is kept.
        $best = null;
        $feedback = [];
        foreach ([1, 2] as $attempt) {
            $article = $this->attempt($idea, $locale, $facts, $feedback);
            if ($article === null) {
                continue;
            }
            $feedback = $this->missed($article, $locale);
            if ($best === null || count($feedback) <= $best[1]) {
                $best = [$article, count($feedback)];
            }
            if ($feedback === []) {
                break;
            }
        }

        return $best[0] ?? null;
    }

    /**
     * What the article misses of the blog's search checklist (App\Services\Blog\PostSeoCheck),
     * said for the AI. Related phrases the article does not use are dropped beforehand.
     *
     * @param  array<string, mixed>  $article
     * @return list<string>
     */
    private function missed(array &$article, string $locale): array
    {
        $checker = app(PostSeoCheck::class);
        $post = new Post([...$article, 'locale' => $locale]);
        $text = $checker->normalize(html_entity_decode(strip_tags($post->bodyHtml()->toHtml()), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $article['keywords'] = collect($article['keywords'] ?? [])->filter(fn (string $word) => str_contains($text, $checker->normalize($word)))->values()->all() ?: null;
        $post->keywords = $article['keywords'];
        $keyword = $article['focus_keyword'];

        return collect($checker->run($post))->reject(fn (array $check) => $check['ok'])->map(fn (array $check) => match ($check['key']) {
            'body_length' => "The article had {$check['params']['words']} words; the sections together must have at least 750.",
            'keyword_repeated' => "The focus keyword \"{$keyword}\" appeared {$check['params']['count']} times; use it letter for letter at least 3 times across the sections.",
            'keyword_starts_title' => "The title must start with the focus keyword \"{$keyword}\".",
            'keyword_in_title' => "The title must contain the focus keyword \"{$keyword}\".",
            'keyword_in_intro' => "Use the focus keyword \"{$keyword}\" in the first sentence.",
            'keyword_in_heading' => "Use the focus keyword \"{$keyword}\" in one section heading.",
            'description_length' => "The meta description had {$check['params']['length']} characters; write 120 to 155.",
            'title_length' => 'The title was too long or too short; write 35 to 55 characters.',
            default => null,
        })->filter()->values()->all();
    }

    /**
     * @param  array<string, mixed>  $facts
     * @param  list<string>  $feedback
     * @return array<string, mixed>|null
     */
    private function attempt(BlogIdea $idea, string $locale, array $facts, array $feedback): ?array
    {
        $language = $locale === 'ar' ? 'Arabic (Modern Standard, clear and simple)' : 'English';
        $input = (string) json_encode(array_filter(['LANGUAGE' => $language, 'KIND' => $idea->kind, 'FACTS' => $facts, 'NOTES' => $idea->notes, 'FEEDBACK' => $feedback]), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        $rules = str_replace(['LANGUAGE', 'SITE'], [$locale === 'ar' ? 'Arabic' : 'English', $this->branding->name($locale)], self::RULES);
        $answer = $this->ai->for('blog_article')->json($rules, $input, temperature: 0.6, timeout: 150);

        $title = $this->clean($answer['title'] ?? '');
        $sections = collect($answer['sections'] ?? [])->filter(fn ($section) => is_array($section) && $this->clean($section['body'] ?? '') !== '')->values();
        if ($title === '' || $sections->count() < 3 || ($locale === 'ar' && ! preg_match('/\p{Arabic}/u', $title))) {
            Log::warning('blog.idea_draft_failed', ['idea' => $idea->id, 'locale' => $locale]);

            return null;
        }

        $body = $sections->map(fn (array $section, int $index) => trim(($index > 0 || $this->clean($section['heading'] ?? '') !== '' ? '## '.$this->clean($section['heading'] ?? '')."\n\n" : '').$this->clean($section['body'])))->all();
        if ($links = $this->links($idea, $locale)) {
            $body[] = '## '.__('blog_ideas.article.links', [], $locale)."\n\n".implode("\n", array_map(fn (array $link) => "- [{$link[0]}]({$link[1]})", $links));
        }
        $keyword = mb_substr($this->clean($answer['focus_keyword'] ?? '') ?: $title, 0, 120);
        $description = $this->clean($answer['meta_description'] ?? '');
        $faq = collect($answer['faq'] ?? [])->filter(fn ($item) => is_array($item) && filled($item['question'] ?? null) && filled($item['answer'] ?? null))
            ->take(6)->map(fn (array $item) => ['question' => mb_substr($this->clean($item['question']), 0, 200), 'answer' => mb_substr($this->clean($item['answer']), 0, 1200)])->values()->all();

        return [
            'title' => mb_substr($title, 0, 190),
            'slug' => Post::slugFrom($keyword),
            'focus_keyword' => $keyword,
            'keywords' => collect($answer['keywords'] ?? [])->filter(fn ($word) => is_string($word) && trim($word) !== '')->map(fn (string $word) => mb_substr(trim($word), 0, 80))->take(5)->values()->all() ?: null,
            'meta_title' => mb_substr($title, 0, 70),
            'meta_description' => mb_strlen($description) <= 160 ? $description : mb_substr($description, 0, 159).'…',
            'excerpt' => mb_substr($this->clean($answer['excerpt'] ?? ''), 0, 500) ?: null,
            'body' => implode("\n\n", $body)."\n",
            'faq' => $faq ?: null,
        ];
    }

    /** @return list<array{0: string, 1: string}> the site's pages for the topic: the thread it came from, then plans */
    private function links(BlogIdea $idea, string $locale): array
    {
        $links = [];
        if ($idea->source instanceof ForumThread) {
            $links[] = [__('blog_ideas.article.page.forum', [], $locale), $this->urls->for($idea->source->url(), $locale)];
        }
        $links[] = [__('blog_ideas.article.pricing', [], $locale), $this->urls->for(route('pricing'), $locale)];

        return $links;
    }

    /** @param  array<string, mixed>  $article */
    private function save(BlogIdea $idea, string $locale, array $article, string $hash, ?int $translationOf): Post
    {
        $post = Post::query()->firstOrNew(['locale' => $locale, 'source' => self::SOURCE, 'source_key' => (string) $idea->id]);
        $slug = $article['slug'] ?: 'article-'.$idea->id;
        if (Post::query()->where('locale', $locale)->where('slug', $slug)->whereKeyNot($post->id ?? 0)->exists()) {
            $slug .= '-'.$idea->id;
        }
        $post->fill([
            ...$article,
            'slug' => $slug,
            'translation_of_id' => $translationOf,
            'category_id' => BlogCategory::query()->where('slug', BlogIdea::CATEGORIES[$idea->kind] ?? 'articles')->value('id'),
            'status' => 'draft',
            'published_at' => null,
            'facts_hash' => $hash,
        ])->save();

        return $post;
    }

    private function fail(BlogIdea $idea, string $reason): bool
    {
        $idea->update(['status' => $idea->post_id ? 'drafted' : 'failed', 'error' => $reason]);

        return false;
    }

    private function clean(mixed $text): string
    {
        return is_string($text) ? trim(preg_replace("/\n{3,}/", "\n\n", str_replace(["\r\n", '#'], ["\n", ''], strip_tags($text)))) : '';
    }
}
