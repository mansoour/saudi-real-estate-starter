<?php

namespace App\Models;

use App\Jobs\SubmitToIndexNow;
use App\Notifications\StaffAlerts;
use App\Support\TitleCase;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\HtmlString;
use League\CommonMark\Environment\Environment;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\ExternalLink\ExternalLinkExtension;
use League\CommonMark\Extension\GithubFlavoredMarkdownExtension;
use League\CommonMark\Extension\HeadingPermalink\HeadingPermalinkExtension;
use League\CommonMark\MarkdownConverter;

/**
 * A blog post: an article, news, a guide, or a comparison, written for search (focus
 * keyword, meta title and description, common questions). One language first; a
 * translation points to its original. Written by staff or drafted by AI from an article idea.
 */
#[Fillable([
    'locale', 'translation_of_id', 'category_id', 'slug', 'title', 'focus_keyword', 'keywords',
    'meta_title', 'meta_description', 'excerpt', 'body', 'faq', 'allow_comments', 'cover_path', 'cover_alt',
    'author_id', 'status', 'published_at', 'source', 'source_key', 'facts_hash',
])]
class Post extends Model
{
    public const STATUSES = ['draft', 'published'];

    /** Addresses the blog's own pages use, so no post may take them. */
    public const RESERVED_SLUGS = ['posts', 'categories', 'category'];

    /** manual: written by staff; the others are drafted from the site's data, comparisons or article ideas. */
    public const SOURCES = ['manual', 'idea'];

    public const LOCALES = ['ar', 'en'];

    public const DISK = 'media';

    /** @var array{0: string, 1: HtmlString}|null The last rendered body, by its Markdown. */
    private ?array $rendered = null;

    protected static function booted(): void
    {
        // Published (or its address changed while published): search engines hear of it at once (IndexNow).
        static::saved(function (Post $post): void {
            if ($post->isPublished() && ($post->wasRecentlyCreated || $post->wasChanged(['status', 'published_at', 'slug']))) {
                SubmitToIndexNow::dispatch([$post->url()])->afterCommit();
            }
            // Live for the first time: staff hear of it once per article (not of each translation).
            if ($post->isPublished() && $post->translation_of_id === null && ($post->wasRecentlyCreated || $post->wasChanged('status'))) {
                StaffAlerts::send('staff_post_published', ['post' => (string) $post->title], $post->url());
            }
        });

        static::saving(function (Post $post): void {
            if (! str_starts_with((string) $post->locale, 'en')) {
                return;
            }

            foreach (['title', 'meta_title'] as $field) {
                if (is_string($post->{$field})) {
                    $post->{$field} = TitleCase::english($post->{$field});
                }
            }
        });
    }

    protected function casts(): array
    {
        return ['keywords' => 'array', 'faq' => 'array', 'published_at' => 'datetime', 'views' => 'integer', 'allow_comments' => 'boolean'];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(BlogCategory::class, 'category_id');
    }

    public function comments(): HasMany
    {
        return $this->hasMany(BlogComment::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    /** The original this post translates. */
    public function original(): BelongsTo
    {
        return $this->belongsTo(self::class, 'translation_of_id');
    }

    /** The translation of this post. */
    public function translation(): HasOne
    {
        return $this->hasOne(self::class, 'translation_of_id');
    }

    /**
     * @param  Builder<Post>  $query
     */
    public function scopePublished(Builder $query): void
    {
        $query->where('status', 'published')->whereNotNull('published_at')->where('published_at', '<=', now());
    }

    public function isPublished(): bool
    {
        return $this->status === 'published' && $this->published_at !== null && $this->published_at->lte(now());
    }

    public function url(): string
    {
        return route('blog.show', $this->slug);
    }

    public function coverUrl(): ?string
    {
        return $this->cover_path ? route('media.blog-cover', $this).'?v='.substr(md5($this->cover_path), 0, 8) : null;
    }

    /** The cover in three sizes, so phones and lists download what they show. */
    public function coverSrcset(): ?string
    {
        $url = $this->coverUrl();

        return $url ? "{$url}&w=480 480w, {$url}&w=800 800w, {$url} 1400w" : null;
    }

    public function seoTitle(): string
    {
        return $this->meta_title ?: $this->title;
    }

    public function seoDescription(): string
    {
        return $this->meta_description ?: str($this->excerpt ?: strip_tags($this->bodyHtml()->toHtml()))->squish()->limit(160, '…')->toString();
    }

    /**
     * The body as HTML: raw HTML in the Markdown is shown as text, unsafe links are dropped,
     * headings get ids (for the contents list) and links to other sites open in a new tab.
     */
    public function bodyHtml(): HtmlString
    {
        $body = (string) $this->body;
        if ($this->rendered !== null && $this->rendered[0] === $body) {
            return $this->rendered[1];
        }

        $environment = new Environment([
            'html_input' => 'escape',
            'allow_unsafe_links' => false,
            'heading_permalink' => ['insert' => 'none', 'apply_id_to_heading' => true, 'id_prefix' => 's', 'fragment_prefix' => 's', 'min_heading_level' => 2, 'max_heading_level' => 3],
            'external_link' => ['internal_hosts' => [(string) parse_url((string) config('app.url'), PHP_URL_HOST)], 'open_in_new_window' => true, 'noopener' => 'external', 'noreferrer' => ''],
        ]);
        $environment->addExtension(new CommonMarkCoreExtension);
        $environment->addExtension(new GithubFlavoredMarkdownExtension);
        $environment->addExtension(new HeadingPermalinkExtension);
        $environment->addExtension(new ExternalLinkExtension);

        $this->rendered = [$body, new HtmlString((string) (new MarkdownConverter($environment))->convert($body))];

        return $this->rendered[1];
    }

    /**
     * The article's main headings, for the contents list.
     *
     * @return list<array{id: string, text: string}>
     */
    public function contents(): array
    {
        preg_match_all('#<h2[^>]*id="([^"]+)"[^>]*>(.*?)</h2>#su', $this->bodyHtml()->toHtml(), $matches, PREG_SET_ORDER);

        return array_map(fn (array $match) => ['id' => $match[1], 'text' => html_entity_decode(strip_tags($match[2]))], $matches);
    }

    /** Minutes to read, at about 200 words a minute. */
    public function readingMinutes(): int
    {
        return max(1, (int) ceil(self::wordCount((string) $this->body) / 200));
    }

    /** Words in Markdown text, in any script. */
    public static function wordCount(string $markdown): int
    {
        return preg_match_all('/[\p{L}\p{N}]+/u', $markdown);
    }

    /**
     * A web address from a title, keeping Arabic letters ("قبول جامعي في جامعة ليدز" →
     * "قبول-جامعي-في-جامعة-ليدز").
     */
    public static function slugFrom(string $text): string
    {
        $slug = mb_strtolower(trim($text));
        $slug = preg_replace('/[^\p{L}\p{N}]+/u', '-', $slug) ?? $slug;

        return mb_substr(trim($slug, '-'), 0, 180);
    }

    public function deleteCover(): void
    {
        if ($this->cover_path) {
            Storage::disk(self::DISK)->delete($this->cover_path);
        }
    }
}
