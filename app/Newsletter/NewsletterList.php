<?php

namespace App\Newsletter;

use App\Mail\NewsletterConfirmMail;
use App\Models\NewsletterSubscriber;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * The one newsletter list. A member's choice (sign-up, notification settings) is mirrored
 * here; a visitor subscribes with an email and confirms it from the email sent to it.
 * Unsubscribing from a newsletter email updates the member's choice as well.
 */
class NewsletterList
{
    /** Mirrors a member's "news and offers by email" choice onto the list. */
    public function syncMember(User $user, string $source = 'settings'): void
    {
        $subscriber = NewsletterSubscriber::query()->where('user_id', $user->id)->first()
            ?? NewsletterSubscriber::query()->where('email', strtolower($user->email))->first();

        if ($user->marketing_opt_in) {
            $subscriber ??= new NewsletterSubscriber(['token' => Str::random(48), 'source' => $source]);
            $subscriber->fill([
                'email' => strtolower($user->email),
                'user_id' => $user->id,
                'locale' => $user->locale ?: app()->getLocale(),
                // The account's email is already verified: no confirmation email.
                'confirmed_at' => $subscriber->isActive() ? $subscriber->confirmed_at : now(),
                'unsubscribed_at' => null,
            ])->save();

            return;
        }

        if ($subscriber && $subscriber->unsubscribed_at === null) {
            $subscriber->forceFill(['user_id' => $user->id, 'unsubscribed_at' => now()])->save();
        }
    }

    /** The member's email changed: the list follows it. */
    public function emailChanged(User $user): void
    {
        NewsletterSubscriber::query()->where('user_id', $user->id)->update(['email' => strtolower($user->email)]);
    }

    /**
     * A visitor (or a member who is not signed in) subscribes with an email. A member signed
     * in with that email is subscribed at once; anyone else receives a confirmation email.
     *
     * @return 'subscribed'|'confirm'|'already'
     */
    public function subscribe(string $email, string $locale, ?User $signedIn = null): string
    {
        $email = strtolower(trim($email));

        if ($signedIn && strtolower($signedIn->email) === $email) {
            $wasActive = (bool) $signedIn->marketing_opt_in;
            $signedIn->setMarketingOptIn(true);

            return $wasActive ? 'already' : 'subscribed';
        }

        $subscriber = NewsletterSubscriber::query()->where('email', $email)->first();
        if ($subscriber?->isActive()) {
            return 'already';
        }

        $subscriber ??= new NewsletterSubscriber(['email' => $email, 'source' => 'website']);
        $subscriber->fill(['locale' => $locale, 'token' => Str::random(48), 'confirmed_at' => null, 'unsubscribed_at' => null])->save();
        Mail::to($email)->locale($locale)->send(new NewsletterConfirmMail($subscriber));

        return 'confirm';
    }

    public function confirm(NewsletterSubscriber $subscriber): void
    {
        if ($subscriber->user) {
            $subscriber->user->setMarketingOptIn(true);
        }
        $subscriber->forceFill(['confirmed_at' => $subscriber->confirmed_at ?? now(), 'unsubscribed_at' => null])->save();
    }

    public function unsubscribe(NewsletterSubscriber $subscriber): void
    {
        $subscriber->forceFill(['unsubscribed_at' => $subscriber->unsubscribed_at ?? now()])->save();
        // A member's own choice follows, so their notification settings show it.
        $subscriber->user?->setMarketingOptIn(false);
    }
}
