<?php

namespace App\Listeners;

use App\Models\SignInDevice;
use App\Models\User;
use App\Notifications\MemberNotification;
use Illuminate\Auth\Events\Login;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;

/**
 * Recognises the browser of each sign-in by a long-lived random cookie. A sign-in from a
 * browser the member has not used before (and not their very first) is reported to them,
 * so a stranger's sign-in is noticed.
 */
class NotifyNewSignIn
{
    private const COOKIE_MINUTES = 60 * 24 * 365 * 2;

    public function handle(Login $event): void
    {
        $user = $event->user;
        $request = request();

        if (! $user instanceof User) {
            return;
        }

        $token = (string) $request->cookie(SignInDevice::COOKIE);
        $known = $token !== '' ? SignInDevice::query()->where('user_id', $user->id)->where('token_hash', hash('sha256', $token))->first() : null;

        if ($known) {
            $known->update(['last_seen_at' => now(), 'ip' => $request->ip()]);

            return;
        }

        $hadDevices = SignInDevice::query()->where('user_id', $user->id)->exists();
        $token = Str::random(40);
        SignInDevice::query()->create([
            'user_id' => $user->id,
            'token_hash' => hash('sha256', $token),
            'user_agent' => Str::limit((string) $request->userAgent(), 250, ''),
            'ip' => $request->ip(),
            'last_seen_at' => now(),
        ]);
        Cookie::queue(Cookie::make(SignInDevice::COOKIE, $token, self::COOKIE_MINUTES, httpOnly: true, sameSite: 'lax'));

        if ($hadDevices) {
            $user->notify(new MemberNotification('new_login', [
                'device' => SignInDevice::describe($request->userAgent()),
                'ip' => (string) $request->ip(),
                'time' => now(config('saas.business_timezone'))->format('Y-m-d H:i'),
            ], route('profile.edit')));
        }
    }
}
