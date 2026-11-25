<?php

namespace App\Models;

use Database\Factories\MemberProfileFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * What a member shows others in the community. The account name and email stay private;
 * others see the display name (else the username), photo and, depending on visibility,
 * the details.
 */
#[Fillable(['username', 'display_name', 'avatar_path', 'bio', 'headline', 'company', 'city', 'country_code', 'website_url', 'social_links', 'visibility', 'comments_enabled'])]
class MemberProfile extends Model
{
    /** @use HasFactory<MemberProfileFactory> */
    use HasFactory;

    /** public: anyone; members: signed-in members; private: name and photo only. */
    public const VISIBILITIES = ['public', 'members', 'private'];

    public const USERNAME_PATTERN = '/^[a-z0-9_]{3,30}$/';

    /**
     * Social networks a member can link: network => [icon, allowed hosts].
     */
    public const SOCIAL = [
        'linkedin' => ['linkedin', ['linkedin.com']],
        'x' => ['twitter', ['x.com', 'twitter.com']],
        'instagram' => ['instagram', ['instagram.com']],
        'tiktok' => ['at-sign', ['tiktok.com']],
        'snapchat' => ['at-sign', ['snapchat.com']],
        'youtube' => ['youtube', ['youtube.com', 'youtu.be']],
        'github' => ['github', ['github.com']],
        'facebook' => ['facebook', ['facebook.com']],
    ];

    /** How a username becomes an address, per network ({u}: the username). */
    private const SOCIAL_PROFILE_PATHS = [
        'linkedin' => 'https://www.linkedin.com/in/{u}',
        'x' => 'https://x.com/{u}',
        'instagram' => 'https://www.instagram.com/{u}',
        'tiktok' => 'https://www.tiktok.com/@{u}',
        'snapchat' => 'https://www.snapchat.com/add/{u}',
        'youtube' => 'https://www.youtube.com/@{u}',
        'github' => 'https://github.com/{u}',
        'facebook' => 'https://www.facebook.com/{u}',
    ];

    /**
     * Social links as members type them: a username («name» or «@name») becomes the network's
     * address, and an address without https:// gets it. Anything else is left for validation.
     *
     * @param  array<string, mixed>  $links
     * @return array<string, mixed>
     */
    public static function normalizeSocial(array $links): array
    {
        foreach ($links as $network => $value) {
            if (! is_string($value) || ! isset(self::SOCIAL_PROFILE_PATHS[$network])) {
                continue;
            }
            $value = trim($value);
            if ($value === '') {
                $links[$network] = null;
            } elseif (preg_match('/^@?([A-Za-z0-9._-]{1,60})$/', $value, $match)) {
                $links[$network] = str_replace('{u}', $match[1], self::SOCIAL_PROFILE_PATHS[$network]);
            } elseif (! preg_match('#^[a-z]+://#i', $value)) {
                $links[$network] = 'https://'.ltrim($value, '/');
            } else {
                $links[$network] = $value;
            }
        }

        return $links;
    }

    protected function casts(): array
    {
        return ['social_links' => 'array', 'comments_enabled' => 'boolean'];
    }

    /**
     * @return HasMany<MemberProfileComment, $this>
     */
    public function comments(): HasMany
    {
        return $this->hasMany(MemberProfileComment::class, 'profile_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Whether $viewer may see the details (bio, work, links), not just name and photo.
     */
    public function detailsVisibleTo(?User $viewer): bool
    {
        return match (true) {
            $viewer?->id === $this->user_id => true,
            $this->visibility === 'public' => true,
            $this->visibility === 'members' => $viewer !== null,
            default => false,
        };
    }
}
