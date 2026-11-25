<?php

namespace App\Models;

use App\Extension\ExtensionPairingService;
use App\Localization\LocaleRegistry;
use App\Localization\LocalizedUrls;
use App\Newsletter\NewsletterList;
use App\Notifications\QueuedResetPassword;
use App\Notifications\QueuedVerifyEmail;
use App\Settings\SettingsService;
use App\Support\UploadStorage;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

#[Fillable(['name', 'email', 'phone', 'password', 'locale'])]
#[Hidden(['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes', 'two_factor_last_step', 'failed_login_attempts', 'locked_until', 'notification_preferences', 'admin_seen'])]
class User extends Authenticatable implements HasLocalePreference, MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasRoles, Notifiable;

    /**
     * Records the member's choice about news and offers by email, with when they agreed.
     */
    public function setMarketingOptIn(bool $optIn): void
    {
        if ($optIn !== (bool) $this->marketing_opt_in) {
            $this->forceFill(['marketing_opt_in' => $optIn, 'marketing_opt_in_at' => $optIn ? now() : null])->save();
        }
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    public function newsletterSubscription(): HasOne
    {
        return $this->hasOne(NewsletterSubscriber::class);
    }

    /** The member chose a password (accounts made with Google or Apple start without one they know). */
    /**
     * Signs out every paired browser extension (their Sanctum tokens). Called when the password
     * is reset or changed, so a device paired by someone else does not outlive the recovery.
     */
    public function endExtensionSessions(): void
    {
        $this->tokens()->where('name', ExtensionPairingService::TOKEN_NAME)->delete();
    }

    public function hasOwnPassword(): bool
    {
        return $this->password_set_at !== null;
    }

    /** Apple's "Hide my email" address: it forwards to the member, but it is not their own email. */
    public function usesPrivateRelayEmail(): bool
    {
        return str_ends_with(strtolower((string) $this->email), '@privaterelay.appleid.com');
    }

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'password_set_at' => 'datetime',
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery_codes' => 'encrypted:array',
            'two_factor_confirmed_at' => 'datetime',
            'two_factor_last_step' => 'integer',
            'failed_login_attempts' => 'integer',
            'locked_until' => 'datetime',
            'notification_preferences' => 'array',
            'admin_seen' => 'array',
            'terms_accepted_at' => 'datetime',
            'marketing_opt_in' => 'boolean',
            'marketing_opt_in_at' => 'datetime',
            'trial_ends_at' => 'datetime',
        ];
    }

    public function isLockedOut(): bool
    {
        return $this->locked_until !== null && $this->locked_until->isFuture();
    }

    public function hasTwoFactorEnabled(): bool
    {
        return $this->two_factor_confirmed_at !== null && $this->two_factor_secret !== null;
    }

    protected static function booted(): void
    {
        // The free plan's trial from sign-up, as long as set in Settings → Trials (0: no end).
        static::creating(function (User $user): void {
            $days = (int) app(SettingsService::class)->get('trials.free_days');
            $user->trial_ends_at ??= $days > 0 ? now()->addDays($days) : null;
        });

        // API tokens are polymorphic (no foreign key), so remove them with the account.
        // Everything else the member owns is removed by database cascades.
        static::deleting(function (User $user) {
            $user->tokens()->delete();

            if ($avatar = $user->memberProfile?->avatar_path) {
                UploadStorage::disk()->delete($avatar);
            }
        });

        // The member's newsletter choice and email always reach the newsletter list.
        static::saved(function (User $user): void {
            if ($user->wasRecentlyCreated ? $user->marketing_opt_in : $user->wasChanged('marketing_opt_in')) {
                app(NewsletterList::class)->syncMember($user, $user->wasRecentlyCreated ? 'signup' : 'settings');
            }
            if (! $user->wasRecentlyCreated && $user->wasChanged('email')) {
                app(NewsletterList::class)->emailChanged($user);
            }
        });
    }

    /**
     * @return HasOne<MemberProfile, $this>
     */
    public function memberProfile(): HasOne
    {
        return $this->hasOne(MemberProfile::class);
    }

    /**
     * The photo the member chose for their community profile, used wherever their picture
     * appears (menus, posts, reviews, comments); null when they have none.
     */
    public function avatarUrl(): ?string
    {
        $path = $this->memberProfile?->avatar_path;

        return $path ? route('media.avatar', $this).'?v='.substr(md5($path), 0, 8) : null;
    }

    /**
     * The name others see in the community: the display name, else the username, else the
     * first word of the account name.
     */
    /** The first word of the member's own name: how emails and the bots greet them. */
    public function firstName(): string
    {
        return (string) strtok(trim($this->name), ' ');
    }

    public function publicName(): string
    {
        return $this->memberProfile?->display_name
            ?: $this->memberProfile?->username
            ?: (string) strtok(trim($this->name), ' ');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class)->latest();
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class)->latest('starts_at');
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }

    public function onboardingState(): HasOne
    {
        return $this->hasOne(OnboardingState::class);
    }

    public function sendEmailVerificationNotification(): void
    {
        $this->notify(new QueuedVerifyEmail);
    }

    /**
     * @param  string  $token
     */
    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new QueuedResetPassword($token));
    }

    /**
     * Queued notifications and mail render in the recipient's language.
     */
    /** The member's language while it is on, else the site's main language (emails, notifications). */
    public function preferredLocale(): ?string
    {
        return app(LocaleRegistry::class)->isActive($this->locale) ? $this->locale : app(LocalizedUrls::class)->defaultLocale();
    }
}
