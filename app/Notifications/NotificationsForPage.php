<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Notifications\DatabaseNotification;

/**
 * A notification is read once its page has been seen, however it was reached: from the bell, from
 * the admin menu's counts, from a link or typed in. Pages are compared by path alone (the language,
 * filters and #section do not matter, nor www).
 */
class NotificationsForPage
{
    /** How many of the latest unread notifications are looked at. */
    private const LOOK_AT = 100;

    /** Marks the member's unread notifications that point at this page as read; how many there were. */
    public function read(User $user, string $url): int
    {
        $page = self::path($url);
        $ids = $user->unreadNotifications()->latest()->limit(self::LOOK_AT)->get(['id', 'data'])
            ->filter(fn (DatabaseNotification $notification) => is_string($notification->data['url'] ?? null) && self::path($notification->data['url']) === $page)
            ->modelKeys();

        return $ids === [] ? 0 : $user->unreadNotifications()->whereKey($ids)->update(['read_at' => now()]);
    }

    public static function path(string $url): string
    {
        return '/'.trim((string) parse_url($url, PHP_URL_PATH), '/');
    }
}
