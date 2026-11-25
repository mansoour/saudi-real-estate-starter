<?php

namespace App\Http\Controllers\Community;

use App\Billing\Entitlements;
use App\Http\Controllers\Controller;
use App\Models\ForumAttachment;
use App\Models\ForumCategory;
use App\Models\ForumPost;
use App\Models\ForumThread;
use App\Services\Community\ForumAccess;
use App\Services\Community\ForumService;
use App\Services\Community\ForumThreadPage;
use App\Services\Community\PostRenderer;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Starting a thread, reading one (posts with their authors, view counter), following it,
 * and moderators pinning, locking or moving it.
 */
class ThreadController extends Controller
{
    public function __construct(
        private readonly ForumAccess $access,
        private readonly ForumService $forums,
    ) {}

    public function create(Request $request): View|RedirectResponse
    {
        $user = $request->user();

        if (! $user->memberProfile?->username) {
            return $this->needsUsername();
        }

        $categories = $this->access->postableCategories($user);
        abort_if($categories->isEmpty(), 403);

        return view('community.create', [
            'categories' => $categories,
            'selected' => (string) $request->query('category', ''),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();

        if (! $user->memberProfile?->username) {
            return $this->needsUsername();
        }

        $category = $this->access->postableCategories($user)->firstWhere('slug', (string) $request->input('category'));
        $data = $request->validate([
            'category' => ['required', 'string', Rule::in($this->access->postableCategories($user)->pluck('slug'))],
            'prefix' => ['nullable', 'string', 'max:40', Rule::in(array_keys($category?->prefixChoices() ?? [])), Rule::requiredIf((bool) $category?->prefix_required)],
            'title' => ['required', 'string', 'min:8', 'max:150'],
            'body' => ['required', 'string', 'min:10', 'max:20000'],
            'images' => ['nullable', 'array', 'max:'.ForumAttachment::MAX_PER_POST, Rule::prohibitedIf(! app(Entitlements::class)->allows($user, 'community_pictures'))],
            'images.*' => ['file', 'mimes:png,jpg,jpeg,webp', 'max:'.ForumAttachment::MAX_KB, 'dimensions:max_width=8000,max_height=8000'],
        ], ['images.prohibited' => __('errors.feature_unavailable')]);

        $thread = $this->forums->startThread($user, ForumCategory::query()->where('slug', $data['category'])->firstOrFail(), trim($data['title']), $data['body'], $request->file('images', []), $data['prefix'] ?? null);

        return redirect()->to($thread->url());
    }

    public function show(Request $request, ForumThread $thread, PostRenderer $renderer, ?string $slug = null): View|RedirectResponse
    {
        $user = $request->user();
        $thread->load(['category.parent', 'author']);
        abort_unless($this->access->canView($user, $thread->category), $user ? 403 : 404);

        if ($slug !== $thread->slug) {
            return redirect()->to($thread->url().($request->query('page') ? '?page='.(int) $request->query('page') : ''), 301);
        }

        $this->forums->recordView($thread);

        $posts = $thread->posts()->with(['author.memberProfile', 'author.roles', 'editor', 'attachments'])->orderBy('id')->paginate(ForumThreadPage::PER_PAGE);
        $authorIds = $posts->getCollection()->pluck('user_id')->unique()->all();

        return view('community.thread', [
            'thread' => $thread,
            'posts' => $posts,
            'html' => $posts->getCollection()->mapWithKeys(fn (ForumPost $post) => [$post->id => $renderer->html($post->body)]),
            'accepted' => $thread->accepted_post_id ? ForumPost::query()->with('author.memberProfile')->find($thread->accepted_post_id) : null,
            'votedIds' => $user ? DB::table('forum_post_votes')->where('user_id', $user->id)->whereIn('post_id', $posts->getCollection()->pluck('id'))->pluck('post_id')->all() : [],
            'authorStats' => $this->authorStats($authorIds),
            'following' => $user && $thread->followers()->where('users.id', $user->id)->exists(),
            'access' => $this->access,
            'canReply' => $this->access->canReply($user, $thread),
            'needsUsername' => $user && ! $user->memberProfile?->username,
            'moderator' => $this->access->isModerator($user),
            // Main categories with their sections: one with sections only groups them, so it is a heading, not a choice.
            'moveTargets' => $this->access->isModerator($user) ? $this->access->visibleTree($user) : collect(),
        ]);
    }

    public function follow(Request $request, ForumThread $thread): RedirectResponse
    {
        abort_unless($this->access->canView($request->user(), $thread->category), 403);
        $thread->followers()->toggle([$request->user()->id]);

        return back();
    }

    public function moderate(Request $request, ForumThread $thread): RedirectResponse
    {
        abort_unless($this->access->isModerator($request->user()), 403);

        $data = $request->validate([
            'is_pinned' => ['sometimes', 'boolean'],
            'is_locked' => ['sometimes', 'boolean'],
            'category_id' => ['sometimes', 'integer', 'exists:forum_categories,id', function (string $attribute, mixed $value, \Closure $fail): void {
                // Threads go in a section; a main category with sections only groups them.
                if (ForumCategory::query()->where('parent_id', $value)->exists()) {
                    $fail(__('community.moderation.move_to_section'));
                }
            }],
        ]);

        $this->forums->moderate($request->user(), $thread, array_map(fn ($value) => is_numeric($value) && ! is_bool($value) ? (int) $value : (bool) $value, $data));

        return redirect()->to($thread->fresh()->url())->with('status', 'thread-updated');
    }

    /**
     * Replies, helpful votes received and accepted answers per author, for the author cards.
     *
     * @param  list<int>  $userIds
     * @return array<int, array{posts: int, helpful: int, answers: int}>
     */
    private function authorStats(array $userIds): array
    {
        $posts = ForumPost::query()->whereIn('user_id', $userIds)->selectRaw('user_id, sum(case when is_first then 0 else 1 end) as replies, coalesce(sum(helpful_count), 0) as helpful')->groupBy('user_id')->get()->keyBy('user_id');
        $answers = ForumPost::query()->whereIn('user_id', $userIds)->whereIn('id', ForumThread::query()->whereNotNull('accepted_post_id')->select('accepted_post_id'))
            ->selectRaw('user_id, count(*) as answers')->groupBy('user_id')->pluck('answers', 'user_id');

        $stats = [];

        foreach ($userIds as $id) {
            $stats[$id] = ['replies' => (int) ($posts[$id]->replies ?? 0), 'helpful' => (int) ($posts[$id]->helpful ?? 0), 'answers' => (int) ($answers[$id] ?? 0)];
        }

        return $stats;
    }

    private function needsUsername(): RedirectResponse
    {
        return redirect()->route('member-profile.edit')->with('status', 'community-username-needed');
    }
}
