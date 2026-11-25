<?php

namespace App\Http\Controllers\Community;

use App\Billing\Entitlements;
use App\Http\Controllers\Controller;
use App\Models\ForumAttachment;
use App\Models\ForumPost;
use App\Models\ForumReport;
use App\Models\ForumThread;
use App\Services\Community\ForumAccess;
use App\Services\Community\ForumService;
use App\Services\Community\PostRenderer;
use App\Support\UploadStorage;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

/**
 * Replies and what can be done to a post: edit, remove, mark helpful, accept as the
 * answer, report.
 */
class PostController extends Controller
{
    public function __construct(
        private readonly ForumAccess $access,
        private readonly ForumService $forums,
    ) {}

    /** The editor's preview: the Markdown rendered exactly as a post shows it, raw HTML escaped. */
    public function preview(Request $request, PostRenderer $renderer): JsonResponse
    {
        $data = $request->validate(['body' => ['nullable', 'string', 'max:20000']]);

        return response()->json(['html' => $renderer->html($data['body'] ?? '')]);
    }

    public function store(Request $request, ForumThread $thread): RedirectResponse
    {
        $user = $request->user();
        abort_unless($this->access->canReply($user, $thread), 403);

        if (! $user->memberProfile?->username) {
            return redirect()->route('member-profile.edit')->with('status', 'community-username-needed');
        }

        $data = $request->validate([
            'body' => ['required', 'string', 'min:2', 'max:20000'],
            'images' => ['nullable', 'array', 'max:'.ForumAttachment::MAX_PER_POST, Rule::prohibitedIf(! app(Entitlements::class)->allows($user, 'community_pictures'))],
            'images.*' => ['file', 'mimes:png,jpg,jpeg,webp', 'max:'.ForumAttachment::MAX_KB, 'dimensions:max_width=8000,max_height=8000'],
        ], ['images.prohibited' => __('errors.feature_unavailable')]);
        $post = $this->forums->reply($user, $thread, $data['body'], $request->file('images', []));

        return redirect()->to($this->forums->postUrl($post));
    }

    public function edit(Request $request, ForumPost $post): View
    {
        abort_unless($this->access->canEdit($request->user(), $post), 403);

        return view('community.edit-post', ['post' => $post->load('thread.category')]);
    }

    public function update(Request $request, ForumPost $post): RedirectResponse
    {
        abort_unless($this->access->canEdit($request->user(), $post), 403);

        $data = $request->validate([
            'title' => [$post->is_first ? 'required' : 'prohibited', 'string', 'min:8', 'max:150'],
            'body' => ['required', 'string', 'min:2', 'max:20000'],
        ]);

        $this->forums->edit($request->user(), $post, $data['body'], isset($data['title']) ? trim($data['title']) : null);

        return redirect()->to($this->forums->postUrl($post->fresh()));
    }

    public function destroy(Request $request, ForumPost $post): RedirectResponse
    {
        abort_unless($this->access->canDelete($request->user(), $post), 403);
        $thread = $post->thread;
        $this->forums->delete($request->user(), $post);

        return $post->is_first
            ? redirect()->route('community.categories.show', $thread->category)->with('status', 'thread-deleted')
            : redirect()->to($thread->url())->with('status', 'post-deleted');
    }

    public function helpful(Request $request, ForumPost $post): RedirectResponse
    {
        $user = $request->user();
        abort_unless($this->access->canView($user, $post->thread->category) && $user->hasVerifiedEmail(), 403);
        abort_if($post->user_id === $user->id, 422);

        $this->forums->toggleHelpful($user, $post);

        return redirect()->to($this->forums->postUrl($post));
    }

    public function accept(Request $request, ForumPost $post): RedirectResponse
    {
        $thread = $post->thread;
        abort_unless($this->access->canAccept($request->user(), $thread) && ! $post->is_first, 403);

        $this->forums->accept($request->user(), $thread, $thread->accepted_post_id === $post->id ? null : $post);

        return redirect()->to($this->forums->postUrl($post));
    }

    /**
     * A post's picture, for whoever may read the thread.
     */
    public function attachment(Request $request, ForumAttachment $attachment, UploadStorage $uploads): Response
    {
        $post = $attachment->post;
        abort_unless($post && $post->thread && $this->access->canView($request->user(), $post->thread->category), 404);

        return $uploads->response($attachment->path, $attachment->mime);
    }

    public function report(Request $request, ForumPost $post): RedirectResponse
    {
        $user = $request->user();
        abort_unless($this->access->canView($user, $post->thread->category), 403);
        abort_if($post->user_id === $user->id, 422);

        $data = $request->validate([
            'reason' => ['required', Rule::in(ForumReport::REASONS)],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $this->forums->report($user, $post, $data['reason'], $data['note'] ?? null);

        return redirect()->to($this->forums->postUrl($post))->with('status', 'post-reported');
    }
}
