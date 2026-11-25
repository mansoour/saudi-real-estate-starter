<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Support\Facades\Notification;

/**
 * Tells staff about something on the site (a support message, a report, a new member, a
 * failed sync…): everyone with a role chosen for the alert in Admin → Staff alerts,
 * except the person who caused it. Each chooses how in their notification settings.
 */
final class StaffAlerts
{
    /**
     * @param  array<string, scalar|null>  $params
     */
    public static function send(string $type, array $params, string $url, ?User $except = null): void
    {
        $settings = app(StaffAlertSettings::class)->for($type);

        if (! $settings['enabled'] || $settings['roles'] === [] || ! NotificationCatalog::isStaffAlert($type)) {
            return;
        }

        // The staff member whose action this is never hears of it themselves (webhooks act for no one).
        $actor = request()->is('webhooks/*') ? null : auth()->user();
        $except ??= $actor instanceof User && $actor->can('admin.access') ? $actor : null;

        $staff = User::role($settings['roles'])->when($except, fn ($q) => $q->whereKeyNot($except->getKey()))->get()
            ->filter(fn (User $user) => $user->can('admin.access'));

        if ($staff->isNotEmpty()) {
            Notification::send($staff, new MemberNotification($type, $params, $url));
        }
    }
}
