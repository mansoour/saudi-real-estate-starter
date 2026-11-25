<?php

namespace App\Http\Controllers;

use App\Notifications\NotificationCatalog;
use App\Notifications\NotificationPresenter;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * The member's notifications page, opening one (marks it read), marking all read, and
 * the notification settings page.
 */
class NotificationController extends Controller
{
    public function index(Request $request, NotificationPresenter $presenter): View
    {
        $notifications = $request->user()->notifications()->latest()->paginate(25);

        return view('notifications.index', [
            'notifications' => $notifications,
            'items' => $presenter->presentAll($notifications->getCollection()),
        ]);
    }

    public function open(Request $request, string $notification): RedirectResponse
    {
        $record = $request->user()->notifications()->findOrFail($notification);
        $record->markAsRead();
        $url = $record->data['url'] ?? null;

        // Only addresses on this site are followed.
        return is_string($url) && str_starts_with($url, url('/')) ? redirect()->to($url) : redirect()->route('notifications.index');
    }

    public function readAll(Request $request): RedirectResponse
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return back();
    }

    /** Which notifications the member gets, in the app and by email, and the newsletter. */
    public function settings(Request $request): View
    {
        return view('notifications.settings', ['user' => $request->user()]);
    }

    public function preferences(Request $request): RedirectResponse
    {
        $submitted = (array) $request->input('preferences', []);
        $saved = $request->user()->notification_preferences ?? [];
        // Telegram and WhatsApp show only once linked; until then their choices are kept.
        $shown = NotificationCatalog::shownChannels($request->user());
        $preferences = [];

        foreach (array_keys(NotificationCatalog::TYPES) as $type) {
            foreach (NotificationCatalog::CHANNELS as $channel) {
                $preferences[$type][$channel] = ! in_array($channel, $shown, true)
                    ? ($saved[$type][$channel] ?? null)
                    : filter_var($submitted[$type][$channel] ?? false, FILTER_VALIDATE_BOOLEAN);
            }
            $preferences[$type] = array_filter($preferences[$type], fn ($value) => $value !== null);
        }

        $request->user()->forceFill(['notification_preferences' => $preferences])->save();
        $request->user()->setMarketingOptIn($request->boolean('marketing_opt_in'));

        return redirect()->route('notifications.settings')->with('status', 'notification-preferences-saved');
    }
}
