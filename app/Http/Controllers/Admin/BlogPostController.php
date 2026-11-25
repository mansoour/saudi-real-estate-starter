<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BlogCategory;
use App\Models\Post;
use App\Services\Audit\AuditLogger;
use App\Services\Blog\PostSeoCheck;
use App\Services\Blog\PublishingSchedule;
use App\Settings\SettingsService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Blog posts: written by staff or drafted by AI from article ideas, each with its search fields
 * and checklist. Drafts stay hidden until published.
 */
class BlogPostController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function index(Request $request, PublishingSchedule $schedule, SettingsService $settings): View
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::in(Post::STATUSES)],
            'category' => ['nullable', 'integer'],
            'source' => ['nullable', Rule::in(Post::SOURCES)],
            'q' => ['nullable', 'string', 'max:120'],
        ]);

        $posts = Post::query()
            ->when($filters['status'] ?? null, fn ($query, string $status) => $query->where('status', $status))
            ->when($filters['category'] ?? null, fn ($query, int $category) => $query->where('category_id', $category))
            ->when($filters['source'] ?? null, fn ($query, string $source) => $query->where('source', $source))
            ->when($filters['q'] ?? null, fn ($query, string $q) => $query->where(fn ($inner) => $inner->where('title', 'like', "%{$q}%")->orWhere('focus_keyword', 'like', "%{$q}%")))
            ->with('category')
            ->latest('updated_at')
            ->paginate(30)
            ->withQueryString();

        return view('admin.blog.index', [
            'posts' => $posts,
            'filters' => $filters,
            'categories' => BlogCategory::query()->orderBy('sort_order')->get(),
            'autoPublish' => ['enabled' => $schedule->enabled(), 'waiting' => $schedule->waiting(), 'today' => $schedule->scheduledToday(), 'per_day' => (int) $settings->get('blog.auto_publish_per_day')],
        ]);
    }

    public function create(): View
    {
        return $this->form(new Post(['locale' => config('saas.default_locale'), 'status' => 'draft', 'allow_comments' => true]));
    }

    public function store(Request $request): RedirectResponse
    {
        $post = new Post(['author_id' => $request->user()->id, 'source' => 'manual']);
        $this->save($request, $post);
        $this->audit->record('blog.created', $post, ['title' => $post->title, 'status' => $post->status]);

        return redirect()->route('admin.blog.edit', $post)->with('status', 'post-saved');
    }

    public function edit(Post $post): View
    {
        return $this->form($post);
    }

    public function update(Request $request, Post $post): RedirectResponse
    {
        $this->save($request, $post);
        $this->audit->record('blog.updated', $post, ['title' => $post->title, 'status' => $post->status]);

        return redirect()->route('admin.blog.edit', $post)->with('status', 'post-saved');
    }

    public function destroy(Post $post): RedirectResponse
    {
        $post->deleteCover();
        $post->delete();
        $this->audit->record('blog.deleted', null, ['title' => $post->title]);

        return redirect()->route('admin.blog.index')->with('status', 'post-deleted');
    }

    /**
     * Publish, unpublish or delete several posts at once.
     */
    public function bulk(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(['publish', 'draft', 'delete'])],
            'ids' => ['required', 'array', 'max:200'],
            'ids.*' => ['integer'],
        ]);

        $posts = Post::query()->whereKey($data['ids'])->get();
        foreach ($posts as $post) {
            match ($data['action']) {
                'publish' => $post->update(['status' => 'published', 'published_at' => $post->published_at ?? now()]),
                'draft' => $post->update(['status' => 'draft']),
                'delete' => tap($post, fn (Post $post) => $post->deleteCover())->delete(),
            };
        }
        $this->audit->record('blog.bulk', null, ['action' => $data['action'], 'count' => $posts->count()]);

        return back()->with('status', 'bulk-'.$data['action'])->with('count', $posts->count());
    }

    /**
     * The editor's preview: the Markdown rendered exactly as the post page shows it.
     */
    public function preview(Request $request): JsonResponse
    {
        $body = (string) $request->validate(['body' => ['nullable', 'string', 'max:100000']])['body'];

        return response()->json(['html' => (new Post(['body' => $body]))->bodyHtml()->toHtml()]);
    }

    private function form(Post $post): View
    {
        return view('admin.blog.form', [
            'post' => $post,
            'checks' => $post->exists ? app(PostSeoCheck::class)->run($post) : [],
            'categories' => BlogCategory::query()->orderBy('sort_order')->get(),
            'originals' => Post::query()->whereNull('translation_of_id')->whereKeyNot($post->id ?? 0)->orderBy('title')->pluck('title', 'id'),
        ]);
    }

    private function save(Request $request, Post $post): void
    {
        $data = $request->validate([
            'locale' => ['required', Rule::in(Post::LOCALES)],
            'translation_of_id' => ['nullable', 'integer', Rule::exists('posts', 'id')->whereNull('translation_of_id'), Rule::notIn([$post->id])],
            'category_id' => ['required', 'integer', Rule::exists('blog_categories', 'id')],
            'title' => ['required', 'string', 'max:190'],
            'slug' => ['nullable', 'string', 'max:180', 'regex:/^[\p{L}\p{N}]+(?:-[\p{L}\p{N}]+)*$/u'],
            'focus_keyword' => ['nullable', 'string', 'max:120'],
            'keywords' => ['nullable', 'string', 'max:600'],
            'meta_title' => ['nullable', 'string', 'max:70'],
            'meta_description' => ['nullable', 'string', 'max:170'],
            'excerpt' => ['nullable', 'string', 'max:500'],
            'body' => ['required', 'string', 'max:100000'],
            'faq' => ['nullable', 'array', 'max:12'],
            'faq.*.question' => ['nullable', 'string', 'max:200'],
            'faq.*.answer' => ['nullable', 'string', 'max:1200', 'required_with:faq.*.question'],
            'cover' => ['nullable', 'file', 'mimes:png,jpg,jpeg,webp', 'max:2048', 'dimensions:min_width=600,max_width=3000,max_height=3000'],
            'cover_alt' => ['nullable', 'string', 'max:190'],
            'remove_cover' => ['boolean'],
            'allow_comments' => ['boolean'],
            'status' => ['required', Rule::in(Post::STATUSES)],
            'published_at' => ['nullable', 'date'],
        ], ['slug.regex' => __('admin.blog.slug_hint')]);

        $slug = ($data['slug'] ?? null) ?: Post::slugFrom($data['title']);
        validator(['slug' => $slug], ['slug' => [Rule::notIn(Post::RESERVED_SLUGS), Rule::unique('posts', 'slug')->where('locale', $data['locale'])->ignore($post->id)]])->validate();

        $post->fill([
            ...collect($data)->except(['cover', 'remove_cover', 'keywords', 'faq', 'published_at'])->all(),
            'slug' => $slug,
            'allow_comments' => $request->boolean('allow_comments'),
            'keywords' => collect(preg_split('/[,،\n]+/u', (string) ($data['keywords'] ?? '')))->map(fn (string $word) => trim($word))->filter()->unique()->values()->all() ?: null,
            'faq' => collect($data['faq'] ?? [])->filter(fn (array $item) => filled($item['question'] ?? null))
                ->map(fn (array $item) => ['question' => trim($item['question']), 'answer' => trim((string) $item['answer'])])->values()->all() ?: null,
            'published_at' => ($data['published_at'] ?? null) ?: ($data['status'] === 'published' ? ($post->published_at ?? now()) : null),
        ]);

        if (($request->boolean('remove_cover') || $request->file('cover')) && $post->cover_path) {
            $post->deleteCover();
            $post->cover_path = null;
        }

        if ($request->file('cover') instanceof UploadedFile) {
            $file = $request->file('cover');
            $post->cover_path = 'blog/'.Str::random(16).'.'.($file->guessExtension() === 'jpeg' ? 'jpg' : $file->guessExtension());
            Storage::disk(Post::DISK)->put($post->cover_path, $file->getContent());
        }

        $post->save();
    }
}
