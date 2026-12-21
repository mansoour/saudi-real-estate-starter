<?php

namespace App\Support;

use App\Enums\Permission;
use App\Models\ChatContact;
use App\Models\ChatMessage;
use App\Models\KnowledgeQuestion;
use App\Models\Order;
use App\Models\OrderRequest;
use App\Models\PropertyRequest;
use App\Models\SupportConversation;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * The counts beside items in the administration menu: unread support conversations, chats
 * with messages since they were last opened (muted people left out), chat questions
 * waiting for review, paid orders to prepare and open order requests. Only for what the staff
 * member may open; zero shows nothing.
 */
final class AdminBadges
{
    /**
     * Keyed by the menu item: its route, or its section's name.
     *
     * @return array<string, int>
     */
    public static function for(User $user): array
    {
        return array_filter([
            // Visitors' requests nobody has picked up yet.
            'admin.requests.index' => $user->can(Permission::RequestsManage->value)
                ? PropertyRequest::query()->where('status', 'new')->count() : 0,
            'admin.support.index' => $user->can(Permission::SupportAccess->value)
                ? SupportConversation::query()->where('is_spam', false)->where('is_unread', true)->count() : 0,
            'chats' => $user->can(Permission::ChatsInbox->value)
                ? ChatContact::query()->whereNull('muted_at')->whereHas('messages', fn (Builder $q) => $q->where('direction', ChatMessage::IN)
                    ->where(fn (Builder $q) => $q->whereNull('chat_contacts.inbox_read_at')->orWhereColumn('chat_messages.created_at', '>', 'chat_contacts.inbox_read_at')))->count() : 0,
            'knowledge' => $user->can(Permission::KnowledgeManage->value)
                ? KnowledgeQuestion::query()->whereIn('status', KnowledgeQuestion::NEEDS_REVIEW)->count() : 0,
            // Paid (or cash on delivery) orders waiting to be prepared, and customers' open requests.
            'orders' => $user->can(Permission::StoreView->value)
                ? Order::query()->toFulfil()->count() + OrderRequest::query()->where('status', 'open')->count() : 0,
        ]);
    }

    /**
     * Counts on the pages (tabs) of a section, keyed by route: what is new since this staff member
     * last opened the page (self::since()). No page counts one at the moment.
     *
     * @return array<string, int>
     */
    public static function tabs(User $user): array
    {
        return [];
    }

    /**
     * The staff member opened the page: its count starts again from now. Kept with the account
     * (not the cache, which deploys and "Clear cache" empty), without touching its updated time.
     */
    public static function seen(User $user, string $route): void
    {
        $seen = [...($user->admin_seen ?? []), $route => now()->timestamp];
        DB::table('users')->where('id', $user->id)->update(['admin_seen' => json_encode($seen)]);
        $user->setAttribute('admin_seen', $seen)->syncOriginalAttribute('admin_seen');
    }

    /** When the member last opened the page; the past week when never. */
    private static function since(User $user, string $route): Carbon
    {
        $seen = ($user->admin_seen ?? [])[$route] ?? null;

        return $seen ? Carbon::createFromTimestamp((int) $seen) : now()->subWeek();
    }
}
