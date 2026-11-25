<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\WriteBlogIdea;
use App\Models\BlogIdea;
use App\Models\Post;
use App\Services\Audit\AuditLogger;
use App\Services\Blog\ArticleIdeas;
use App\Services\Blog\IdeaArticleWriter;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

/**
 * Admin → Blog → Article ideas: topics found in the site's activity or added by staff, AI writing a
 * whole article for each (Arabic and English drafts), and the time each goes live.
 */
class BlogIdeaController extends Controller
{
    /** The statuses shown together unless one is chosen: everything still to do. */
    private const OPEN = ['idea', 'writing', 'failed'];

    public function __construct(private readonly AuditLogger $audit) {}

    public function index(Request $request, IdeaArticleWriter $writer): View
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::in(BlogIdea::STATUSES)],
            'kind' => ['nullable', Rule::in(BlogIdea::KINDS)],
        ]);

        return view('admin.blog.ideas', [
            'ideas' => BlogIdea::query()->with(['post.translation'])
                ->whereIn('status', isset($filters['status']) ? [$filters['status']] : self::OPEN)
                ->when($filters['kind'] ?? null, fn ($query, string $kind) => $query->where('kind', $kind))
                ->orderByRaw("case status when 'writing' then 0 when 'failed' then 1 else 2 end")
                ->orderBy('scheduled_at')->latest('id')->paginate(30)->withQueryString(),
            'counts' => BlogIdea::query()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status')->map(fn ($total) => (int) $total)->all(),
            'filters' => ['status' => $filters['status'] ?? null, 'kind' => $filters['kind'] ?? null],
            'aiAvailable' => $writer->available(),
            'writing' => BlogIdea::query()->where('status', 'writing')->exists(),
        ]);
    }

    /** A topic of staff's own, with what the article should cover. */
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(['label' => ['required', 'string', 'max:250'], 'notes' => ['nullable', 'string', 'max:2000']]);
        $idea = BlogIdea::query()->create([...$data, 'kind' => 'custom', 'status' => 'idea', 'created_by' => $request->user()->id]);
        $this->audit->record('blog.idea_added', $idea);

        return redirect()->route('admin.blog.ideas.index')->with('status', 'blog-idea-added');
    }

    /** Looks for new topics now (it also runs every day). */
    public function find(ArticleIdeas $ideas): RedirectResponse
    {
        return redirect()->route('admin.blog.ideas.index')->with('status', 'blog-ideas-found')->with('found', $ideas->find());
    }

    /** AI writes the article (in the queue, as it takes a minute or two); written drafts are written again. */
    public function write(Request $request, BlogIdea $idea): RedirectResponse
    {
        $this->queue(collect([$idea]), $request);

        return back()->with('status', 'blog-idea-writing');
    }

    /** Write or set aside several ideas at once. */
    public function bulk(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(['write', 'dismiss', 'restore'])],
            'ids' => ['required', 'array', 'max:50'],
            'ids.*' => ['integer'],
        ]);
        $ideas = BlogIdea::query()->whereKey($data['ids'])->get();
        match ($data['action']) {
            'write' => $this->queue($ideas, $request),
            'dismiss' => $ideas->whereIn('status', ['idea', 'failed', 'drafted'])->each->update(['status' => 'dismissed']),
            'restore' => $ideas->where('status', 'dismissed')->each(fn (BlogIdea $idea) => $idea->update(['status' => $idea->post_id ? 'drafted' : 'idea'])),
        };
        $this->audit->record('blog.ideas_bulk', null, ['action' => $data['action'], 'count' => $ideas->count()]);

        return back()->with('status', $data['action'] === 'write' ? 'blog-idea-writing' : 'blog-ideas-updated');
    }

    public function update(Request $request, BlogIdea $idea): RedirectResponse
    {
        $data = $request->validate([
            'notes' => ['nullable', 'string', 'max:2000'],
            'status' => ['nullable', Rule::in(['idea', 'dismissed'])],
        ]);
        $changes = $request->has('notes') ? ['notes' => $data['notes']] : [];
        if (isset($data['status']) && $idea->status !== 'scheduled') {
            // Back from set aside: to its drafts when it has them.
            $changes['status'] = $data['status'] === 'idea' && $idea->post_id ? 'drafted' : $data['status'];
        }
        $idea->update($changes);

        return back()->with('status', 'blog-ideas-updated');
    }

    /** Both articles go live at the time chosen (Riyadh time; now when empty or past). */
    public function schedule(Request $request, BlogIdea $idea): RedirectResponse
    {
        $data = $request->validate(['publish_at' => ['nullable', 'date']]);
        abort_unless(in_array($idea->status, ['drafted', 'scheduled'], true) && $idea->post !== null, 422);
        $at = filled($data['publish_at'] ?? null) ? Carbon::parse($data['publish_at'], config('saas.business_timezone'))->utc() : now();
        $at = $at->isPast() ? now() : $at;
        foreach ($this->articles($idea) as $post) {
            $post->update(['status' => 'published', 'published_at' => $at]);
        }
        $idea->update(['status' => 'scheduled', 'scheduled_at' => $at]);
        $this->audit->record('blog.idea_scheduled', $idea, ['at' => $at->toIso8601String()]);

        return back()->with('status', 'blog-idea-scheduled');
    }

    /** Back to drafts, if it has not gone live yet. */
    public function unschedule(BlogIdea $idea): RedirectResponse
    {
        abort_unless($idea->status === 'scheduled' && ! $idea->isPublished(), 422);
        foreach ($this->articles($idea) as $post) {
            $post->update(['status' => 'draft', 'published_at' => null]);
        }
        $idea->update(['status' => 'drafted', 'scheduled_at' => null]);

        return back()->with('status', 'blog-idea-unscheduled');
    }

    /** @param  Collection<int, BlogIdea>  $ideas */
    private function queue($ideas, Request $request): void
    {
        foreach ($ideas as $idea) {
            // An article already live is not written again.
            if (in_array($idea->status, ['writing', 'scheduled'], true)) {
                continue;
            }
            $idea->update(['status' => 'writing', 'error' => null]);
            WriteBlogIdea::dispatch($idea->id);
            $this->audit->record('blog.idea_writing', $idea, actor: $request->user());
        }
    }

    /** @return list<Post> the Arabic article and its English version */
    private function articles(BlogIdea $idea): array
    {
        return array_values(array_filter([$idea->post, $idea->post?->translation]));
    }
}
