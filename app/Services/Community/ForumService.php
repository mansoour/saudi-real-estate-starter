<?php

namespace App\Services\Community;

use App\Models\ForumAttachment;
use App\Models\ForumCategory;
use App\Models\ForumPost;
use App\Models\ForumReport;
use App\Models\ForumThread;
use App\Models\MemberProfile;
use App\Models\User;
use App\Notifications\MemberNotification;
use App\Notifications\StaffAlerts;
use App\Services\Audit\AuditLogger;
use App\Support\UploadStorage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

/**
 * Everything that changes the forums: threads, replies, edits, removals, helpful votes,
 * accepted answers, moderation and reports. Counters on threads and categories are
 * recounted from the posts after each change, so they never drift; notifications go
 * after the change is saved.
 */
class ForumService
{
    public function __construct(
        private readonly PostRenderer $renderer,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Stores pictures for a post on the member-uploads disk (R2 when set up).
     *
     * @param  list<UploadedFile>  $images
     */
    public function attach(ForumPost $post, array $images): void
    {
        foreach (array_slice($images, 0, ForumAttachment::MAX_PER_POST) as $image) {
            $extension = $image->guessExtension() === 'jpeg' ? 'jpg' : (string) $image->guessExtension();
            $path = 'forums/'.$post->thread_id.'/'.$post->id.'-'.Str::random(12).'.'.$extension;
            UploadStorage::disk()->put($path, $image->getContent());
            [$width, $height] = @getimagesize($image->getRealPath()) ?: [null, null];

            $post->attachments()->create(['path' => $path, 'mime' => (string) $image->getMimeType(), 'size' => (int) $image->getSize(), 'width' => $width, 'height' => $height]);
        }
    }

    /**
     * @param  list<UploadedFile>  $images
     */
    public function startThread(User $author, ForumCategory $category, string $title, string $body, array $images = [], ?string $prefix = null): ForumThread
    {
        $thread = DB::transaction(function () use ($author, $category, $title, $body, $prefix) {
            $thread = ForumThread::query()->create([
                'category_id' => $category->id,
                'user_id' => $author->id,
                'title' => $title,
                'prefix' => $prefix,
                'slug' => Str::slug($title) ?: 'thread',
                'last_post_at' => now(),
                'last_post_user_id' => $author->id,
            ]);
            $thread->posts()->create(['user_id' => $author->id, 'body' => $body, 'is_first' => true]);
            $thread->followers()->syncWithoutDetaching([$author->id]);

            StaffAlerts::send('staff_new_thread', ['name' => $author->publicName(), 'thread' => $thread->title], $thread->url(), except: $author);

            return $thread;
        });

        $this->attach($thread->firstPost, $images);
        $this->refreshCategory($category);
        $this->notifyMentions($thread, $thread->firstPost, $author, []);

        return $thread;
    }

    /**
     * @param  list<UploadedFile>  $images
     */
    public function reply(User $author, ForumThread $thread, string $body, array $images = []): ForumPost
    {
        $post = DB::transaction(function () use ($author, $thread, $body) {
            $post = $thread->posts()->create(['user_id' => $author->id, 'body' => $body]);
            $thread->followers()->syncWithoutDetaching([$author->id]);

            return $post;
        });

        $this->attach($post, $images);
        $this->refreshThread($thread);
        $this->refreshCategory($thread->category);

        // A follower who lost access (the thread moved, or their role changed) no longer hears of replies.
        $followers = $thread->followers()->where('users.id', '!=', $author->id)->get()
            ->filter(fn (User $user) => app(ForumAccess::class)->canView($user, $thread->category));
        Notification::send($followers, new MemberNotification('forum_reply', [
            'name' => $author->publicName(),
            'thread' => $thread->title,
            'excerpt' => $post->excerpt(),
        ], $this->postUrl($post)));

        $this->notifyMentions($thread, $post, $author, $followers->pluck('id')->all());
        StaffAlerts::send('staff_forum_reply', ['name' => $author->publicName(), 'thread' => $thread->title, 'excerpt' => $post->excerpt()], $this->postUrl($post), except: $author);

        return $post;
    }

    public function edit(User $editor, ForumPost $post, string $body, ?string $title = null): void
    {
        $post->forceFill(['body' => $body, 'edited_at' => now(), 'edited_by' => $editor->id])->save();

        if ($post->is_first && $title !== null && $title !== $post->thread->title) {
            $post->thread->forceFill(['title' => $title, 'slug' => Str::slug($title) ?: 'thread'])->save();
        }

        if ($editor->id !== $post->user_id) {
            $this->audit->record('forums.post_edited', $post, ['thread' => $post->thread_id]);
        }
    }

    /**
     * Removes a post; removing the opening post removes the whole thread.
     */
    public function delete(User $actor, ForumPost $post): void
    {
        $thread = $post->thread;

        if ($post->is_first) {
            $thread->delete();
        } else {
            $post->delete();

            if ($thread->accepted_post_id === $post->id) {
                $thread->forceFill(['accepted_post_id' => null])->save();
            }

            $this->refreshThread($thread);
        }

        $this->refreshCategory($thread->category);

        if ($actor->id !== $post->user_id) {
            $this->audit->record('forums.post_removed', $post, ['thread' => $thread->id, 'whole_thread' => $post->is_first]);
        }
    }

    /**
     * Marks or unmarks a post as helpful for this member. Returns whether it is now marked.
     */
    public function toggleHelpful(User $voter, ForumPost $post): bool
    {
        $marked = DB::transaction(function () use ($voter, $post) {
            $exists = DB::table('forum_post_votes')->where(['post_id' => $post->id, 'user_id' => $voter->id])->exists();
            $exists
                ? DB::table('forum_post_votes')->where(['post_id' => $post->id, 'user_id' => $voter->id])->delete()
                : DB::table('forum_post_votes')->insert(['post_id' => $post->id, 'user_id' => $voter->id, 'created_at' => now()]);
            $post->forceFill(['helpful_count' => DB::table('forum_post_votes')->where('post_id', $post->id)->count()])->save();

            return ! $exists;
        });

        if ($marked) {
            $post->author->notify(new MemberNotification('forum_rating', ['name' => $voter->publicName(), 'thread' => $post->thread->title], $this->postUrl($post)));
        }

        return $marked;
    }

    public function accept(User $actor, ForumThread $thread, ?ForumPost $post): void
    {
        $thread->forceFill(['accepted_post_id' => $post?->id])->save();

        if ($post && $post->user_id !== $actor->id) {
            $post->author->notify(new MemberNotification('forum_answer', ['name' => $actor->publicName(), 'thread' => $thread->title], $this->postUrl($post)));
        }
    }

    /**
     * @param  array{is_pinned?: bool, is_locked?: bool, category_id?: int}  $changes
     */
    public function moderate(User $moderator, ForumThread $thread, array $changes): void
    {
        $from = $thread->category;
        $thread->forceFill($changes)->save();

        if (isset($changes['category_id']) && $changes['category_id'] !== $from->id) {
            $this->refreshCategory($from);
            $this->refreshCategory($thread->fresh()->category);
        }

        $this->audit->record('forums.thread_moderated', $thread, $changes);
    }

    public function report(User $reporter, ForumPost $post, string $reason, ?string $note): void
    {
        $report = ForumReport::query()->updateOrCreate(
            ['post_id' => $post->id, 'user_id' => $reporter->id],
            ['reason' => $reason, 'note' => $note, 'resolved_at' => null, 'resolved_by' => null, 'resolution' => null],
        );

        if ($report->wasRecentlyCreated) {
            StaffAlerts::send('staff_forum_report', ['reason' => $reason, 'thread' => $post->thread->title], route('admin.forums.reports'), except: $reporter);
        }
    }

    public function resolveReport(User $moderator, ForumReport $report, string $resolution): void
    {
        if ($resolution === 'removed' && $report->post && ! $report->post->trashed()) {
            $this->delete($moderator, $report->post);
        }

        if ($resolution === 'removed' && $report->comment && ! $report->comment->trashed()) {
            $report->comment->delete();
        }

        // Every open report about the same post or comment is closed together.
        ForumReport::query()
            ->when($report->post_id, fn ($q) => $q->where('post_id', $report->post_id), fn ($q) => $q->where('comment_id', $report->comment_id))
            ->whereNull('resolved_at')
            ->update(['resolved_at' => now(), 'resolved_by' => $moderator->id, 'resolution' => $resolution]);
        $this->audit->record('forums.report_resolved', $report, ['resolution' => $resolution]);
    }

    /**
     * Counts a view once per visitor session.
     */
    public function recordView(ForumThread $thread): void
    {
        $key = 'forum_viewed.'.$thread->id;

        if (! session()->has($key)) {
            session()->put($key, true);
            ForumThread::query()->whereKey($thread->id)->increment('views_count');
            $thread->views_count++;
        }
    }

    public function postUrl(ForumPost $post): string
    {
        $position = ForumPost::query()->where('thread_id', $post->thread_id)->where('id', '<', $post->id)->count();
        $page = intdiv($position, ForumThreadPage::PER_PAGE) + 1;

        return route('community.threads.show', ['thread' => $post->thread_id, 'slug' => $post->thread->slug, 'page' => $page > 1 ? $page : null]).'#post-'.$post->id;
    }

    public function refreshThread(ForumThread $thread): void
    {
        $last = ForumPost::query()->where('thread_id', $thread->id)->latest('id')->first();

        $thread->forceFill([
            'replies_count' => max(0, ForumPost::query()->where('thread_id', $thread->id)->count() - 1),
            'last_post_at' => $last?->created_at ?? $thread->created_at,
            'last_post_user_id' => $last?->user_id ?? $thread->user_id,
        ])->save();
    }

    public function refreshCategory(ForumCategory $category): void
    {
        $threads = ForumThread::query()->where('category_id', $category->id);
        $last = (clone $threads)->orderByDesc('last_post_at')->first();

        $category->forceFill([
            'threads_count' => (clone $threads)->count(),
            'posts_count' => ForumPost::query()->whereIn('thread_id', (clone $threads)->select('id'))->count(),
            'last_post_at' => $last?->last_post_at,
            'last_thread_id' => $last?->id,
        ])->save();
    }

    /**
     * @param  list<int>  $alreadyNotified
     */
    private function notifyMentions(ForumThread $thread, ForumPost $post, User $author, array $alreadyNotified): void
    {
        $usernames = $this->renderer->mentionedUsernames($post->body);

        if ($usernames === []) {
            return;
        }

        $users = User::query()
            ->whereIn('id', MemberProfile::query()->whereIn('username', $usernames)->select('user_id'))
            ->whereNotIn('id', [$author->id, ...$alreadyNotified])
            ->get()
            ->filter(fn (User $user) => app(ForumAccess::class)->canView($user, $thread->category));

        Notification::send($users, new MemberNotification('forum_mention', [
            'name' => $author->publicName(),
            'thread' => $thread->title,
            'excerpt' => $post->excerpt(),
        ], $this->postUrl($post)));
    }
}
