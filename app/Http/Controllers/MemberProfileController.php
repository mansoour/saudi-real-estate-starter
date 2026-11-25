<?php

namespace App\Http\Controllers;

use App\Billing\Entitlements;
use App\Models\ForumPost;
use App\Models\ForumReport;
use App\Models\ForumThread;
use App\Models\MemberProfile;
use App\Models\MemberProfileComment;
use App\Models\User;
use App\Notifications\MemberNotification;
use App\Notifications\StaffAlerts;
use App\Services\Community\ForumAccess;
use App\Support\UploadStorage;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

/**
 * The member's community profile: its own edit page, the public page at
 * /community/members/{username} with activity and comments from other members, and
 * the profile photo (member uploads disk).
 */
class MemberProfileController extends Controller
{
    public function edit(Request $request): View
    {
        return view('community.profile-edit', [
            'user' => $request->user(),
            'profile' => $request->user()->memberProfile,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $user = $request->user();
        $profile = $user->memberProfile ?? $user->memberProfile()->make();

        $rules = [
            'username' => ['required', 'string', 'lowercase', 'regex:'.MemberProfile::USERNAME_PATTERN, Rule::unique('member_profiles', 'username')->ignore($profile->id)],
            'display_name' => ['nullable', 'string', 'max:60'],
            'bio' => ['nullable', 'string', 'max:500'],
            'headline' => ['nullable', 'string', 'max:100'],
            'company' => ['nullable', 'string', 'max:150'],
            'city' => ['nullable', 'string', 'max:80'],
            'country_code' => ['nullable', 'string', 'size:2', 'alpha'],
            'website_url' => ['nullable', 'url:https,http', 'max:255'],
            'visibility' => ['required', Rule::in(MemberProfile::VISIBILITIES)],
            'comments_enabled' => ['boolean'],
            'avatar' => ['nullable', 'file', 'mimes:png,jpg,jpeg,webp', 'max:1024', 'dimensions:min_width=64,min_height=64,max_width=2000,max_height=2000'],
            'remove_avatar' => ['boolean'],
        ];

        // A username or a short address becomes the network's full address.
        $request->merge(['social' => MemberProfile::normalizeSocial((array) $request->input('social', []))]);

        foreach (MemberProfile::SOCIAL as $network => [, $hosts]) {
            // Only the network's own addresses, over https.
            $pattern = '#^https://([a-z0-9-]+\.)?('.implode('|', array_map('preg_quote', $hosts)).')/#i';
            $rules["social.{$network}"] = ['nullable', 'url:https', 'max:255', 'regex:'.$pattern];
        }

        $data = $request->validateWithBag('memberProfile', $rules);

        $profile->fill(collect($data)->except(['avatar', 'remove_avatar', 'social'])->all());
        $profile->country_code = isset($data['country_code']) ? strtoupper($data['country_code']) : null;
        $profile->comments_enabled = $request->boolean('comments_enabled');
        $profile->social_links = array_filter($data['social'] ?? [], fn ($url) => filled($url)) ?: null;

        if ($request->boolean('remove_avatar') || $request->file('avatar')) {
            $this->deleteAvatar($profile);
        }

        if ($request->file('avatar') instanceof UploadedFile) {
            $file = $request->file('avatar');
            $path = 'avatars/'.$user->id.'-'.Str::random(10).'.'.($file->guessExtension() === 'jpeg' ? 'jpg' : $file->guessExtension());
            UploadStorage::disk()->put($path, $file->getContent());
            $profile->avatar_path = $path;
        }

        $profile->save();

        return redirect()->route('community.members.show', $profile->username)->with('status', 'member-profile-updated');
    }

    public function show(Request $request, string $username, ForumAccess $access): View
    {
        $profile = MemberProfile::query()->with(['user'])->where('username', $username)->firstOrFail();
        $viewer = $request->user();
        $visible = $access->visibleIds($viewer);
        $threadsInView = ForumThread::query()->whereIn('category_id', $visible)->select('id');
        $replies = ForumPost::query()->where('user_id', $profile->user_id)->where('is_first', false)->whereIn('thread_id', $threadsInView);

        return view('community.member', [
            'profile' => $profile,
            'member' => $profile->user,
            'own' => $viewer?->id === $profile->user_id,
            'showDetails' => $profile->detailsVisibleTo($viewer),
            'activity' => [
                'threads' => ForumThread::query()->with(['category', 'author.memberProfile', 'lastPoster.memberProfile'])->where('user_id', $profile->user_id)->whereIn('category_id', $visible)->latest()->limit(5)->get(),
                'recent_replies' => (clone $replies)->with('thread')->latest()->limit(5)->get(),
                'thread_count' => ForumThread::query()->where('user_id', $profile->user_id)->whereIn('category_id', $visible)->count(),
                'replies' => (clone $replies)->count(),
                'helpful' => (int) ForumPost::query()->where('user_id', $profile->user_id)->whereIn('thread_id', $threadsInView)->sum('helpful_count'),
                'answers' => (clone $replies)->whereIn('id', ForumThread::query()->whereNotNull('accepted_post_id')->select('accepted_post_id'))->count(),
            ],
            'comments' => $profile->comments()->with('author.memberProfile')->latest()->paginate(10)->withQueryString(),
            'canComment' => $this->canComment($viewer, $profile),
            'moderator' => $access->isModerator($viewer),
        ]);
    }

    public function comment(Request $request, string $username): RedirectResponse
    {
        $profile = MemberProfile::query()->where('username', $username)->firstOrFail();
        abort_unless($this->canComment($request->user(), $profile), 403);

        $data = $request->validateWithBag('profileComment', ['body' => ['required', 'string', 'min:2', 'max:1000']]);
        $profile->comments()->create(['user_id' => $request->user()->id, 'body' => $data['body']]);

        if ($profile->user_id !== $request->user()->id) {
            $profile->user->notify(new MemberNotification('profile_comment', [
                'name' => $request->user()->publicName(),
                'excerpt' => Str::limit($data['body'], 140),
            ], route('community.members.show', $profile->username).'#comments'));
        }

        return redirect()->to(route('community.members.show', $profile->username).'#comments')->with('status', 'comment-posted');
    }

    /**
     * The comment's author, the profile's owner or a moderator removes a comment.
     */
    public function destroyComment(Request $request, MemberProfileComment $comment, ForumAccess $access): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->id === $comment->user_id || $user->id === $comment->profile->user_id || $access->isModerator($user), 403);
        $comment->delete();

        return redirect()->to(route('community.members.show', $comment->profile->username).'#comments')->with('status', 'comment-deleted');
    }

    public function reportComment(Request $request, MemberProfileComment $comment): RedirectResponse
    {
        abort_if($comment->user_id === $request->user()->id, 422);
        $data = $request->validate([
            'reason' => ['required', Rule::in(ForumReport::REASONS)],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $report = ForumReport::query()->updateOrCreate(
            ['comment_id' => $comment->id, 'post_id' => null, 'user_id' => $request->user()->id],
            ['reason' => $data['reason'], 'note' => $data['note'] ?? null, 'resolved_at' => null, 'resolved_by' => null, 'resolution' => null],
        );

        if ($report->wasRecentlyCreated) {
            StaffAlerts::send('staff_forum_report', ['reason' => $data['reason'], 'thread' => '@'.$comment->profile->username], route('admin.forums.reports'), except: $request->user());
        }

        return redirect()->to(route('community.members.show', $comment->profile->username).'#comments')->with('status', 'comment-reported');
    }

    public function avatar(User $user, UploadStorage $uploads): Response
    {
        $path = $user->memberProfile?->avatar_path;
        $type = ['png' => 'image/png', 'jpg' => 'image/jpeg', 'webp' => 'image/webp'][pathinfo((string) $path, PATHINFO_EXTENSION)] ?? null;
        abort_unless($path && $type, 404);

        return $uploads->response($path, $type);
    }

    private function canComment(?User $viewer, MemberProfile $profile): bool
    {
        return $viewer !== null
            && $profile->comments_enabled
            && app(Entitlements::class)->allows($viewer, 'profile_comments')
            && $viewer->hasVerifiedEmail()
            && filled($viewer->memberProfile?->username)
            && $profile->detailsVisibleTo($viewer);
    }

    private function deleteAvatar(MemberProfile $profile): void
    {
        if ($profile->avatar_path) {
            UploadStorage::disk()->delete($profile->avatar_path);
            $profile->avatar_path = null;
        }
    }
}
