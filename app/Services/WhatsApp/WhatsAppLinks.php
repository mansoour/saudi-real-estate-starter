<?php

namespace App\Services\WhatsApp;

use App\Models\ChatContact;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Links an account to a WhatsApp number (ADR-016): the website gives a one-time code
 * (thirty minutes) and a wa.me link with "ربط CODE" already typed; whoever sends it from their
 * WhatsApp is linked. Nothing secret is typed. One WhatsApp number per account.
 */
class WhatsAppLinks
{
    private const CACHE_PREFIX = 'saas.whatsapp.link.';

    private const MINUTES = 30;

    /** The message that links: "ربط" or "link", then the code. */
    public const PATTERN = '/^\s*(?:ربط|link)\s*[:\-]?\s*([A-Z0-9]{8})\s*$/iu';

    public function __construct(private readonly AuditLogger $audit, private readonly YCloudClient $ycloud) {}

    /** A new one-time code for this member. */
    public function code(User $user): string
    {
        $code = Str::upper(Str::random(8));
        Cache::put(self::CACHE_PREFIX.$code, $user->id, now()->addMinutes(self::MINUTES));

        return $code;
    }

    /** The wa.me link that opens WhatsApp with the code typed, ready to send. */
    public function startUrl(string $code): ?string
    {
        $from = $this->ycloud->from();

        return $from ? 'https://wa.me/'.ltrim($from, '+').'?text='.rawurlencode('ربط '.$code) : null;
    }

    /** Links whoever sent the code; null when it is unknown or used. */
    public function redeem(ChatContact $contact, string $code): ?User
    {
        $userId = Cache::pull(self::CACHE_PREFIX.Str::upper($code));
        $user = $userId ? User::query()->find($userId) : null;
        if (! $user) {
            return null;
        }

        ChatContact::query()->where('channel', ChatContact::WHATSAPP)->where('user_id', $user->id)
            ->whereKeyNot($contact->id)->update(['user_id' => null, 'linked_at' => null]);
        $contact->update(['user_id' => $user->id, 'linked_at' => now(), 'blocked_at' => null]);
        $this->audit->record('whatsapp.account_linked', $contact, ['phone' => $contact->phone], actor: $user);

        return $user;
    }

    public function unlink(User $user): int
    {
        $unlinked = ChatContact::query()->where('channel', ChatContact::WHATSAPP)->where('user_id', $user->id)->update(['user_id' => null, 'linked_at' => null]);
        if ($unlinked > 0) {
            $this->audit->record('whatsapp.account_unlinked', $user, actor: $user);
        }

        return $unlinked;
    }
}
