<?php

namespace App\Services\Blog;

use App\Models\BlogCategory;
use App\Models\Post;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

/**
 * Moves blog posts between two copies of the site (written locally, published on the server): a
 * .zip with the posts, their sections and covers. Importing adds posts the site does not
 * have; a post it already has (same language and address) is left as it is, unless it is
 * a draft and updating drafts was asked for. Published posts on the site are never changed.
 */
class PostTransfer
{
    public const FORMAT = 'saas-blog-posts';

    public const VERSION = 1;

    private const MAX_POSTS = 500;

    private const MAX_COVER_BYTES = 4 * 1024 * 1024;

    /**
     * Writes the posts (with their sections and covers) to a .zip and returns its path.
     *
     * @param  Collection<int, Post>  $posts
     */
    public function export(Collection $posts): string
    {
        $posts->loadMissing(['category', 'original']);
        $path = tempnam(sys_get_temp_dir(), 'blog').'.zip';
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);

        $entries = [];
        foreach ($posts->values() as $index => $post) {
            $cover = null;
            if ($post->cover_path && Storage::disk(Post::DISK)->exists($post->cover_path)) {
                $cover = 'covers/'.$index.'.'.pathinfo($post->cover_path, PATHINFO_EXTENSION);
                $zip->addFromString($cover, (string) Storage::disk(Post::DISK)->get($post->cover_path));
            }

            $entries[] = [
                'locale' => $post->locale,
                'slug' => $post->slug,
                'translation_of' => $post->original ? ['locale' => $post->original->locale, 'slug' => $post->original->slug] : null,
                'category' => $post->category?->slug,
                ...$post->only(['title', 'focus_keyword', 'keywords', 'meta_title', 'meta_description', 'excerpt', 'body', 'faq', 'allow_comments', 'cover_alt', 'status', 'source', 'source_key', 'facts_hash']),
                'published_at' => $post->published_at?->toIso8601String(),
                'cover' => $cover,
            ];
        }

        $zip->addFromString('posts.json', (string) json_encode([
            'format' => self::FORMAT,
            'version' => self::VERSION,
            'origin' => url('/'),
            'exported_at' => now()->toIso8601String(),
            'categories' => $posts->pluck('category')->filter()->unique('id')
                ->map(fn (BlogCategory $category) => $category->only(['slug', 'name', 'description', 'sort_order', 'is_visible']))->values()->all(),
            'posts' => $entries,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $zip->close();

        return $path;
    }

    /**
     * Adds the posts in the .zip to this site.
     *
     * @return array{created: list<string>, updated: list<string>, skipped: list<string>}
     */
    public function import(string $zipPath, User $actor, bool $asDrafts = false, bool $updateDrafts = false): array
    {
        $zip = new ZipArchive;
        if ($zip->open($zipPath) !== true || ($json = $zip->getFromName('posts.json')) === false) {
            throw new RuntimeException('not_a_bundle');
        }

        $bundle = json_decode($json, true);
        if (! is_array($bundle) || ($bundle['format'] ?? null) !== self::FORMAT || ($bundle['version'] ?? null) !== self::VERSION || ! is_array($bundle['posts'] ?? null) || count($bundle['posts']) > self::MAX_POSTS) {
            throw new RuntimeException('not_a_bundle');
        }

        $result = ['created' => [], 'updated' => [], 'skipped' => []];
        // Links to the site the posts were written on point to this site instead.
        $origin = is_string($bundle['origin'] ?? null) ? rtrim($bundle['origin'], '/') : null;
        $here = rtrim(url('/'), '/');

        DB::transaction(function () use ($bundle, $zip, $actor, $asDrafts, $updateDrafts, $origin, $here, &$result): void {
            $categories = $this->categories((array) ($bundle['categories'] ?? []));

            // Originals first, so their translations can point to them.
            $posts = collect($bundle['posts'])->filter(fn ($entry) => is_array($entry))->sortBy(fn (array $entry) => empty($entry['translation_of']) ? 0 : 1);

            foreach ($posts as $entry) {
                $data = $this->validated($entry);
                if ($data === null) {
                    $result['skipped'][] = (string) ($entry['title'] ?? '?');

                    continue;
                }

                $existing = Post::query()->where('locale', $data['locale'])->where(fn ($query) => $query->where('slug', $data['slug'])
                    ->when($data['source'] !== 'manual' && $data['source_key'], fn ($query) => $query->orWhere(fn ($inner) => $inner->where('source', $data['source'])->where('source_key', $data['source_key']))))
                    ->first();

                if ($existing && ($existing->status === 'published' || ! $updateDrafts)) {
                    $result['skipped'][] = $data['title'];

                    continue;
                }

                $post = $existing ?? new Post(['author_id' => $actor->id]);
                $replace = fn (?string $text) => $text !== null && $origin && $origin !== $here ? str_replace($origin, $here, $text) : $text;
                $status = $asDrafts ? 'draft' : $data['status'];

                $post->fill([
                    ...collect($data)->except(['translation_of', 'category', 'cover', 'published_at'])->all(),
                    'body' => $replace($data['body']),
                    'faq' => $data['faq'] ? collect($data['faq'])->map(fn (array $item) => ['question' => $item['question'], 'answer' => $replace($item['answer'])])->all() : null,
                    'status' => $status,
                    'published_at' => $status === 'published' ? ($data['published_at'] ?? now()) : $data['published_at'],
                    'category_id' => $categories[$data['category']] ?? $post->category_id ?? BlogCategory::query()->orderBy('sort_order')->value('id'),
                    'translation_of_id' => $data['translation_of'] ? Post::query()->where('locale', $data['translation_of']['locale'])->where('slug', $data['translation_of']['slug'])->value('id') : null,
                ]);

                $cover = $data['cover'] ? $zip->getFromName($data['cover']) : false;
                if (is_string($cover) && strlen($cover) <= self::MAX_COVER_BYTES && ($type = @getimagesizefromstring($cover)) && in_array($type[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG, IMAGETYPE_WEBP], true)) {
                    $post->deleteCover();
                    $post->cover_path = 'blog/'.Str::random(16).'.'.[IMAGETYPE_PNG => 'png', IMAGETYPE_JPEG => 'jpg', IMAGETYPE_WEBP => 'webp'][$type[2]];
                    Storage::disk(Post::DISK)->put($post->cover_path, $cover);
                }

                $post->save();

                $result[$existing ? 'updated' : 'created'][] = $post->title;
            }
        });

        $zip->close();

        return $result;
    }

    /**
     * The bundle's sections by address, matched to this site's (created when missing).
     *
     * @param  array<int, mixed>  $categories
     * @return array<string, int>
     */
    private function categories(array $categories): array
    {
        $ids = [];
        foreach ($categories as $category) {
            $slug = is_array($category) ? ($category['slug'] ?? null) : null;
            if (! is_string($slug) || ! preg_match('/^[a-z0-9-]{1,60}$/', $slug) || ! is_array($category['name'] ?? null)) {
                continue;
            }

            $ids[$slug] = BlogCategory::query()->firstOrCreate(['slug' => $slug], [
                'name' => array_map('strval', array_filter($category['name'], 'is_string')),
                'description' => is_array($category['description'] ?? null) ? array_map('strval', array_filter($category['description'], 'is_string')) : null,
                'sort_order' => (int) ($category['sort_order'] ?? 0),
                'is_visible' => (bool) ($category['is_visible'] ?? true),
            ])->id;
        }

        return $ids;
    }

    /**
     * One post from the bundle, checked like the editor checks it; null when unusable.
     *
     * @param  array<string, mixed>  $entry
     * @return array<string, mixed>|null
     */
    private function validated(array $entry): ?array
    {
        $validator = validator($entry, [
            'locale' => ['required', 'in:'.implode(',', Post::LOCALES)],
            'slug' => ['required', 'string', 'max:180', 'regex:/^[\p{L}\p{N}]+(?:-[\p{L}\p{N}]+)*$/u', 'not_in:'.implode(',', Post::RESERVED_SLUGS)],
            'translation_of' => ['nullable', 'array'],
            'translation_of.locale' => ['required_with:translation_of', 'in:'.implode(',', Post::LOCALES)],
            'translation_of.slug' => ['required_with:translation_of', 'string', 'max:180'],
            'category' => ['nullable', 'string', 'max:60'],
            'title' => ['required', 'string', 'max:190'],
            'focus_keyword' => ['nullable', 'string', 'max:120'],
            'keywords' => ['nullable', 'array', 'max:30'],
            'keywords.*' => ['string', 'max:120'],
            'meta_title' => ['nullable', 'string', 'max:70'],
            'meta_description' => ['nullable', 'string', 'max:170'],
            'excerpt' => ['nullable', 'string', 'max:500'],
            'body' => ['required', 'string', 'max:100000'],
            'faq' => ['nullable', 'array', 'max:12'],
            'faq.*.question' => ['required', 'string', 'max:200'],
            'faq.*.answer' => ['required', 'string', 'max:1200'],
            'allow_comments' => ['boolean'],
            'cover' => ['nullable', 'string', 'regex:/^covers\/\d+\.(png|jpg|jpeg|webp)$/'],
            'cover_alt' => ['nullable', 'string', 'max:190'],
            'status' => ['required', 'in:'.implode(',', Post::STATUSES)],
            'published_at' => ['nullable', 'date'],
            'source' => ['nullable', 'in:'.implode(',', Post::SOURCES)],
            'source_key' => ['nullable', 'string', 'max:120'],
            'facts_hash' => ['nullable', 'string', 'max:64'],
        ]);

        if ($validator->fails()) {
            return null;
        }

        $data = $validator->validated();

        return [
            ...array_fill_keys(['translation_of', 'category', 'focus_keyword', 'keywords', 'meta_title', 'meta_description', 'excerpt', 'faq', 'cover', 'cover_alt', 'published_at', 'source_key', 'facts_hash'], null),
            'allow_comments' => true,
            ...$data,
            'source' => $data['source'] ?? 'manual',
        ];
    }
}
