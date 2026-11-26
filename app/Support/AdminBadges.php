<?php

namespace App\Support;

use App\Enums\Permission;
use App\Extension\ExtensionPairingService;
use App\Models\ChatContact;
use App\Models\ChatMessage;
use App\Models\KnowledgeQuestion;
use App\Models\Order;
use App\Models\OrderRequest;
use App\Models\SupportConversation;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * The counts beside items in the administration menu: unread support conversations, chats
 * with messages since they were last opened (muted people left out), chat questions
 * waiting for review, and the members who linked the Chrome extension since this staff member
 * last opened its page (its Fields tab counts the form fields it did not recognise). Only for
 * what the staff member may open; zero shows nothing.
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
            // Members who newly linked the extension.
            'extension' => self::tabs($user)['admin.extension.index'] ?? 0,
        ]);
    }

    /**
     * Counts on the pages (tabs) of a section, keyed by route: the extension's members who
     * linked it, new since this member last looked.
     *
     * @return array<string, int>
     */
    public static function tabs(User $user): array
    {
        if (! $user->can(Permission::UsersActivity->value)) {
            return [];
        }

        return array_filter([
            'admin.extension.index' => PersonalAccessToken::query()->where('name', ExtensionPairingService::TOKEN_NAME)
                ->where('created_at', '>', self::since($user, 'admin.extension.index'))->distinct()->count('tokenable_id'),
        ]);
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
