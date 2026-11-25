<?php

namespace App\Http\Controllers;

use App\Enums\Permission;
use App\Localization\LocaleRegistry;
use App\Models\BlogCategory;
use App\Models\Post;
use App\Notifications\StaffAlerts;
use App\Security\Recaptcha;
use App\Settings\SettingsService;
use App\Support\OptimizedImage;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

/**
 * The public blog: a home page (latest, each section with its newest posts, most read),
 * all posts with search, the sections, each section, and the posts with their comments.
 * Arabic comes first: lists show posts in the visitor's language when there are any,
 * else the Arabic ones, and a post always shows in its own language.
 */
class BlogController extends Controller
{
    public function index(): View
    {
        $locale = $this->listingLocale();
        $latest = $this->published($locale)->with('category')->latest('published_at')->limit(7)->get();
        $categories = BlogCategory::query()->shown()->get()
            ->map(fn (BlogCategory $category) => $category->setRelation('latest', $this->published($locale)->where('category_id', $category->id)->latest('published_at')->limit(3)->get()
                ->each(fn (Post $post) => $post->setRelation('category', $category))))
            ->filter(fn (BlogCategory $category) => $category->latest->isNotEmpty())
            ->values();

        return view('blog.index', [
            'latest' => $latest,
            'categories' => $categories,
            ...$this->sidebar($locale),
        ]);
    }

    public function posts(Request $request): View
    {
        $locale = $this->listingLocale();
        $search = trim((string) ($request->validate(['q' => ['nullable', 'string', 'max:100']])['q'] ?? ''));

        return view('blog.posts', [
            'posts' => $this->published($locale)->with('category')
                ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $inner) => $inner
                    ->where('title', 'like', "%{$search}%")->orWhere('focus_keyword', 'like', "%{$search}%")->orWhere('excerpt', 'like', "%{$search}%")))
                ->latest('published_at')->paginate(12)->withQueryString(),
            'category' => null,
            'search' => $search,
            ...$this->sidebar($locale),
        ]);
    }

    public function categories(): View
    {
        $locale = $this->listingLocale();

        return view('blog.categories', [
            'categories' => $this->categoriesWithCounts($locale)
                ->each(fn (BlogCategory $category) => $category->setRelation('newest', $this->published($locale)->where('category_id', $category->id)->latest('published_at')->first())),
            ...$this->sidebar($locale),
        ]);
    }

    public function category(string $slug): View
    {
        $category = BlogCategory::query()->where('is_visible', true)->where('slug', $slug)->firstOrFail();
        $locale = $this->listingLocale();

        return view('blog.posts', [
            'posts' => $this->published($locale)->with('category')->where('category_id', $category->id)->latest('published_at')->paginate(12)->withQueryString(),
            'category' => $category,
            'search' => '',
            ...$this->sidebar($locale),
        ]);
    }

    public function show(Request $request, string $slug): View
    {
        // Staff who manage the blog also see drafts, to review them before publishing.
        $preview = (bool) $request->user()?->can(Permission::BlogManage->value);
        $post = Post::query()->when(! $preview, fn ($query) => $query->published())->where('slug', $slug)
            ->orderByRaw('locale = ? desc', [App::getLocale()])
            ->with(['translation', 'original', 'author', 'category'])
            ->firstOrFail();

        // Counted once per visitor session, like community threads.
        if ($post->isPublished() && ! $request->session()->has('blog_viewed.'.$post->id)) {
            $request->session()->put('blog_viewed.'.$post->id, true);
            DB::table('posts')->where('id', $post->id)->increment('views');
            $post->views++;
        }

        App::setLocale($post->locale);
        Carbon::setLocale($post->locale);
        view()->share('localeDirection', app(LocaleRegistry::class)->direction($post->locale));

        $alternate = $post->translation ?? $post->original;

        return view('blog.show', [
            'post' => $post,
            'alternate' => $alternate?->isPublished() ? $alternate : null,
            'comments' => $post->comments()->approved()->with('user:id,name', 'user.memberProfile')->oldest()->get(),
            'commentsOpen' => $this->commentsOpen($post),
            'related' => $this->published($post->locale)->where('category_id', $post->category_id)
                ->whereKeyNot($post->id)->latest('published_at')->limit(3)->get(),
        ]);
    }

    public function comment(Request $request, Post $post): RedirectResponse
    {
        abort_unless($post->isPublished() && $this->commentsOpen($post), 404);
        $user = $request->user();

        $data = $request->validate([
            'body' => ['required', 'string', 'min:3', 'max:2000'],
            'author_name' => [$user ? 'nullable' : 'required', 'string', 'max:80'],
            'author_email' => [$user ? 'nullable' : 'required', 'email', 'max:255'],
            // Left empty by people; filled in by bots that complete every field.
            'website' => ['prohibited'],
            'recaptcha_token' => [Rule::requiredIf(fn () => app(Recaptcha::class)->enabledFor('comment')), function (string $attribute, mixed $value, Closure $fail) use ($request) {
                if (! app(Recaptcha::class)->passes('comment', is_string($value) ? $value : null, $request->ip())) {
                    $fail(__('ui.recaptcha.failed'));
                }
            }],
        ], ['recaptcha_token.required' => __('ui.recaptcha.failed')]);

        $review = (string) app(SettingsService::class)->get('blog.comments_review');
        $held = $review === 'all' || ($review === 'guests' && ! $user);

        $comment = $post->comments()->create([
            'user_id' => $user?->id,
            'author_name' => $user ? null : $data['author_name'],
            'author_email' => $user ? null : $data['author_email'],
            'body' => trim($data['body']),
            'status' => $held ? 'pending' : 'approved',
            'ip_hash' => hash('sha256', (string) $request->ip().config('app.key')),
        ]);

        StaffAlerts::send('staff_blog_comment', ['name' => $comment->authorName(), 'post' => $post->title, 'excerpt' => str($comment->body)->squish()->limit(140)->toString()],
            $held ? route('admin.blog.comments.index') : $post->url().'#comments', except: $user);

        return redirect()->to($post->url().'#comments')->with('comment_status', $held ? 'pending' : 'published');
    }

    public function cover(Post $post): Response
    {
        $path = $post->cover_path;
        abort_unless($path && Storage::disk(Post::DISK)->exists($path), 404);

        return app(OptimizedImage::class)->response(Storage::disk(Post::DISK), $path, [
            'Content-Type' => ['png' => 'image/png', 'jpg' => 'image/jpeg', 'webp' => 'image/webp'][pathinfo($path, PATHINFO_EXTENSION)] ?? 'application/octet-stream',
            'Cache-Control' => 'public, max-age=31536000, immutable',
            'X-Content-Type-Options' => 'nosniff',
        ], in_array(request()->integer('w'), [480, 800], true) ? request()->integer('w') : null); // ?w=480, ?w=800: phones and lists
    }

    private function commentsOpen(Post $post): bool
    {
        return $post->allow_comments && (bool) app(SettingsService::class)->get('blog.comments_enabled');
    }

    /**
     * The language lists are shown in: the visitor's when the blog has posts in it, else Arabic.
     */
    private function listingLocale(): string
    {
        return Post::query()->published()->where('locale', App::getLocale())->exists() ? App::getLocale() : 'ar';
    }

    /**
     * @return Builder<Post>
     */
    private function published(string $locale): Builder
    {
        return Post::query()->published()->where('locale', $locale)
            ->where(fn (Builder $query) => $query->whereNull('category_id')->orWhereHas('category', fn (Builder $category) => $category->where('is_visible', true)));
    }

    /**
     * @return Collection<int, BlogCategory>
     */
    private function categoriesWithCounts(string $locale): Collection
    {
        return BlogCategory::query()->shown()
            ->withCount(['posts' => fn (Builder $query) => $query->published()->where('locale', $locale)])
            ->get()->filter(fn (BlogCategory $category) => $category->posts_count > 0)->values();
    }

    /**
     * What every blog list page shows on the side: the sections and the most read posts.
     *
     * @return array{sections: Collection<int, BlogCategory>, popular: Collection<int, Post>}
     */
    private function sidebar(string $locale): array
    {
        return [
            'sections' => $this->categoriesWithCounts($locale),
            'popular' => $this->published($locale)->orderByDesc('views')->latest('published_at')->limit(5)->get(),
        ];
    }
}
