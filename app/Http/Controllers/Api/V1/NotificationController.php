<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Notifications\NotificationPresenter;
use App\Notifications\NotificationsForPage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * The bell in the member app: latest notifications with their text in the request's
 * language, the unread count, and marking read. Asked with the page the member is on (?seen=),
 * the notifications pointing at it are read first, as on the site's pages.
 */
class NotificationController extends Controller
{
    public function index(Request $request, NotificationPresenter $presenter, NotificationsForPage $pages): JsonResponse
    {
        $user = $request->user();
        $seen = $request->validate(['seen' => ['nullable', 'string', 'max:500']])['seen'] ?? null;
        if ($seen !== null) {
            $pages->read($user, $seen);
        }

        return response()->json([
            'data' => $presenter->presentAll($user->notifications()->latest()->limit(20)->get()),
            'meta' => ['unread_count' => $user->unreadNotifications()->count(), 'all_url' => route('notifications.index')],
        ]);
    }

    public function read(Request $request, string $notification): Response
    {
        $request->user()->notifications()->findOrFail($notification)->markAsRead();

        return response()->noContent();
    }

    public function readAll(Request $request): Response
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return response()->noContent();
    }
}
