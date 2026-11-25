<?php

namespace App\Services\Community;

use App\Billing\Entitlements;
use App\Enums\Permission;
use App\Models\ForumCategory;
use App\Models\ForumPost;
use App\Models\ForumThread;
use App\Models\User;
use App\Settings\SettingsService;
use Illuminate\Support\Collection;

/**
 * Who may see and do what in the forums. Moderators (forums.moderate) may view and post
 * everywhere, lock, pin, move and remove. Members post where the category allows, once
 * their email is verified and they have a community username.
 */
class ForumAccess
{
    public function __construct(private readonly SettingsService $settings) {}

    public function isModerator(?User $user): bool
    {
        return (bool) $user?->can(Permission::ForumsModerate->value);
    }

    public function canView(?User $user, ForumCategory $category): bool
    {
        if ($this->isModerator($user)) {
            return true;
        }

        // A main category has no parent to check (and nothing to load).
        if ($category->parent_id && $category->parent && ! $this->canView($user, $category->parent)) {
            return false;
        }

        return match ($category->view_access) {
            'public' => true,
            'members' => $user !== null,
            default => $user !== null && $user->hasAnyRole($category->view_roles ?? []),
        };
    }

    /**
     * Whether the member could post here at all (ignoring a missing username, which the
     * forms ask for).
     */
    public function canPostIn(?User $user, ForumCategory $category): bool
    {
        if (! $user || ! $user->hasVerifiedEmail() || ! $this->canView($user, $category)) {
            return false;
        }

        // Posting is a plan feature (Admin → Plans); switched off, it is off for staff too.
        if (! app(Entitlements::class)->allows($user, 'community_post')) {
            return false;
        }

        if ($this->isModerator($user)) {
            return true;
        }

        if ($category->is_locked) {
            return false;
        }

        return $category->post_access === 'members' || $user->hasAnyRole($category->post_roles ?? []);
    }

    public function canReply(?User $user, ForumThread $thread): bool
    {
        return $this->canPostIn($user, $thread->category) && (! $thread->is_locked || $this->isModerator($user));
    }

    public function canEdit(?User $user, ForumPost $post): bool
    {
        if ($this->isModerator($user)) {
            return true;
        }

        if ($user?->id !== $post->user_id || $post->thread->is_locked) {
            return false;
        }

        $minutes = (int) $this->settings->get('community.edit_minutes');

        return $minutes === 0 || $post->created_at->diffInMinutes(now()) < $minutes;
    }

    /** Authors may delete a reply, or their thread while nobody has replied. */
    public function canDelete(?User $user, ForumPost $post): bool
    {
        if ($this->isModerator($user)) {
            return true;
        }

        return $user?->id === $post->user_id && (! $post->is_first || $post->thread->replies_count === 0);
    }

    public function canAccept(?User $user, ForumThread $thread): bool
    {
        return $user !== null && ($user->id === $thread->user_id || $this->isModerator($user));
    }

    /**
     * Categories the member may view, as a tree: main categories with their children.
     *
     * @return Collection<int, ForumCategory>
     */
    public function visibleTree(?User $user): Collection
    {
        $all = ForumCategory::query()->ordered()->get();
        $byParent = $all->groupBy(fn (ForumCategory $category) => $category->parent_id ?? 0);

        return ($byParent[0] ?? collect())
            ->filter(fn (ForumCategory $main) => $this->canView($user, $main))
            ->each(fn (ForumCategory $main) => $main->setRelation('children', ($byParent[$main->id] ?? collect())
                ->each(fn (ForumCategory $child) => $child->setRelation('parent', $main))
                ->filter(fn (ForumCategory $child) => $this->canView($user, $child))
                ->values()))
            ->values();
    }

    /**
     * Ids of every category the member may view (for lists and search).
     *
     * @return list<int>
     */
    public function visibleIds(?User $user): array
    {
        return $this->visibleTree($user)->flatMap(fn (ForumCategory $main) => [$main->id, ...$main->children->pluck('id')])->values()->all();
    }

    /**
     * Categories the member may start a thread in.
     *
     * @return Collection<int, ForumCategory>
     */
    public function postableCategories(?User $user): Collection
    {
        // A main category with sections only groups them: threads go in a section.
        return $this->visibleTree($user)->flatMap(fn (ForumCategory $main) => $main->children->isEmpty() ? [$main] : $main->children)
            ->filter(fn (ForumCategory $category) => $this->canPostIn($user, $category))
            ->values();
    }
}
