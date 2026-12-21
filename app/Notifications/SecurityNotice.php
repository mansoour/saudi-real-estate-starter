<?php

namespace App\Notifications;

use App\Models\User;

/**
 * Tells a member about a security change on their account, in-app and always by email,
 * so a change they did not make is noticed.
 */
final class SecurityNotice
{
    public const EVENTS = ['password_changed', 'two_factor_enabled', 'two_factor_disabled', 'account_locked', 'email_changed', 'phone_changed'];

    /**
     * @param  array<string, scalar|null>  $params
     */
    public static function send(User $user, string $event, array $params = []): void
    {
        $user->notify(new MemberNotification('security', ['event' => $event, ...$params], route('profile.edit'), forceEmail: true));
    }
}
