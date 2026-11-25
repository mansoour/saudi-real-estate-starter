<?php

namespace App\Services\Live;

use App\Models\SitePresence;
use App\Settings\SettingsService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Records which page each browser session is on, for the admin live view and the forum's
 * "online now". Bots are ignored; writes are limited to one per session every few
 * seconds; the session id is stored hashed and no IP address is kept.
 */
class PresenceTracker
{
    /** One write per session per this many seconds. */
    private const WRITE_EVERY = 15;

    private const BOTS = '/bot|crawl|spider|slurp|preview|monitor|curl|wget|python|headless/i';

    public function __construct(private readonly SettingsService $settings) {}

    public function enabled(): bool
    {
        return (bool) $this->settings->get('engagement.live_visitors') || (bool) $this->settings->get('engagement.forum_online');
    }

    public function record(Request $request, ?string $path = null): void
    {
        if (! $this->enabled() || ! $request->hasSession() || preg_match(self::BOTS, (string) $request->userAgent())) {
            return;
        }

        $key = hash('sha256', $request->session()->getId());
        $path = '/'.ltrim(mb_substr($path ?? $request->path(), 0, 250), '/');

        if (! Cache::add('presence.'.$key.'.'.md5($path), true, self::WRITE_EVERY)) {
            return;
        }

        try {
            $presence = SitePresence::query()->find($key);
            $now = now();

            SitePresence::query()->updateOrCreate(['session_key' => $key], [
                'user_id' => $request->user()?->id,
                'path' => $path === '/' ? '/' : rtrim($path, '/'),
                'device' => preg_match('/Mobile|Android|iPhone|iPad/i', (string) $request->userAgent()) ? 'mobile' : 'desktop',
                'locale' => app()->getLocale(),
                'started_at' => $presence && $presence->last_seen_at->gt($now->copy()->subMinutes(30)) ? $presence->started_at : $now,
                'last_seen_at' => $now,
                // Its visit in the statistics (country, where it came from) for the live view.
                'analytics_session' => $request->session()->get('analytics.visit'),
            ]);
        } catch (Throwable) {
            // Live view is a nicety: never fail a page because of it.
        }
    }
}
