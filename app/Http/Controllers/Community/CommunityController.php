<?php

namespace App\Http\Controllers\Community;

use App\Http\Controllers\Controller;
use App\Models\ForumCategory;
use App\Models\ForumPost;
use App\Models\ForumThread;
use App\Models\MemberProfile;
use App\Services\Community\ForumAccess;
use App\Services\Community\ForumThreadPage;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Reading the forums: the category overview, a category's threads, and search. Only
 * categories the visitor may view appear anywhere.
 */
class CommunityController extends Controller
{
    public const SORTS = ['latest', 'new', 'unanswered', 'popular'];

    public function __construct(private readonly ForumAccess $access) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $tree = $this->access->visibleTree($user);
        $ids = $this->access->visibleIds($user);

        return view('community.index', [
            'tree' => $tree,
            'lastThreads' => ForumThread::query()->with(['lastPoster.memberProfile'])->whereIn('id', ForumCategory::query()->whereIn('id', $ids)->pluck('last_thread_id')->filter())->get()->keyBy('id'),
            'recent' => ForumThread::query()->with(['author.memberProfile', 'category'])->whereIn('category_id', $ids)->latest('last_post_at')->limit(6)->get(),
            'stats' => [
                'threads' => ForumThread::query()->whereIn('category_id', $ids)->count(),
                'replies' => ForumPost::query()->where('is_first', false)->whereIn('thread_id', ForumThread::query()->whereIn('category_id', $ids)->select('id'))->count(),
                'members' => MemberProfile::query()->whereNotNull('username')->count(),
            ],
            'canStart' => $this->access->postableCategories($user)->isNotEmpty(),
        ]);
    }

    public function category(Request $request, ForumCategory $category): View
    {
        $user = $request->user();
        $category->loadMissing('parent');
        abort_unless($this->access->canView($user, $category), $user ? 403 : 404);

        $sort = in_array($request->query('sort'), self::SORTS, true) ? (string) $request->query('sort') : 'latest';
        $children = $category->children()->get()->filter(fn (ForumCategory $child) => $this->access->canView($user, $child->setRelation('parent', $category)))->values();
        // The labels (or countries) its threads use, to show only those threads.
        $labels = $category->prefix_type === null ? [] : array_intersect_key(
            $category->prefixChoices(),
            array_flip(ForumThread::query()->where('category_id', $category->id)->whereNotNull('prefix')->distinct()->pluck('prefix')->all()),
        );
        $label = array_key_exists((string) $request->query('label'), $labels) ? (string) $request->query('label') : null;

        $threads = $this->sorted(
            ForumThread::query()->with(['author.memberProfile', 'lastPoster.memberProfile'])->where('category_id', $category->id)->when($label, fn (Builder $q) => $q->where('prefix', $label)),
            $sort,
        )->paginate(ForumThreadPage::THREADS_PER_PAGE)->withQueryString();

        return view('community.category', [
            'category' => $category,
            'children' => $children,
            'childLastThreads' => ForumThread::query()->with('lastPoster.memberProfile')->whereIn('id', $children->pluck('last_thread_id')->filter())->get()->keyBy('id'),
            'threads' => $threads,
            'sort' => $sort,
            'labels' => $labels,
            'label' => $label,
            'canPost' => $this->access->canPostIn($user, $category),
        ]);
    }

    /** An address of a category that was merged into another: its threads are there, under its label. */
    public function moved(string $slug): RedirectResponse
    {
        [$category, $label] = ForumCategory::MOVED[$slug] ?? abort(404);

        return redirect()->route('community.categories.show', array_filter([$category, 'label' => $label]), 301);
    }

    public function search(Request $request): View
    {
        $term = trim((string) $request->query('q', ''));
        $ids = $this->access->visibleIds($request->user());
        $like = '%'.addcslashes($term, '%_\\').'%';

        $threads = mb_strlen($term) < 2 ? null : ForumThread::query()
            ->with(['author.memberProfile', 'category', 'lastPoster.memberProfile'])
            ->whereIn('category_id', $ids)
            ->where(fn (Builder $q) => $q->where('title', 'like', $like)
                ->orWhereIn('id', ForumPost::query()->where('body', 'like', $like)->select('thread_id')))
            ->latest('last_post_at')
            ->paginate(ForumThreadPage::THREADS_PER_PAGE)
            ->withQueryString();

        return view('community.search', ['term' => $term, 'threads' => $threads]);
    }

    /**
     * @param  Builder<ForumThread>  $query
     * @return Builder<ForumThread>
     */
    private function sorted(Builder $query, string $sort): Builder
    {
        $query->orderByDesc('is_pinned');

        return match ($sort) {
            'new' => $query->latest('created_at'),
            'unanswered' => $query->where('replies_count', 0)->latest('created_at'),
            'popular' => $query->orderByDesc('views_count')->orderByDesc('replies_count'),
            default => $query->latest('last_post_at'),
        };
    }
}
