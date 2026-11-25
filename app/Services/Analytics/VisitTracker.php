<?php

namespace App\Services\Analytics;

use App\Models\AnalyticsJourney;
use App\Models\AnalyticsPageView;
use App\Models\AnalyticsSession;
use App\Models\AnalyticsVisitor;
use App\Notifications\StaffAlerts;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;
use Throwable;

/**
 * Visit statistics on our own server (Admin → Visits). A random id in a first-party cookie
 * tells returning visitors apart; a visit is a run of pages with no gap over 30 minutes.
 * Each visit keeps where it came from (search, social, another site, a campaign or direct),
 * its country (Cloudflare's CF-IPCountry header; no IP address is ever stored), device,
 * browser, language, its pages and its length (kept current by the page's heartbeat).
 * Bots and the administration are left out. Pages are written after they are sent.
 */
class VisitTracker
{
    public const COOKIE = 'saas_vid';

    /** A visit ends after this many seconds without a page or heartbeat. */
    private const IDLE = 1800;

    public const BOTS = '/bot|crawl|spider|slurp|preview|monitor|curl|wget|python|headless|lighthouse|facebookexternalhit|whatsapp|telegram/i';

    private const SEARCH = ['google.', 'bing.', 'yahoo.', 'duckduckgo.', 'yandex.', 'baidu.', 'ecosia.', 'brave.', 'search.'];

    private const SOCIAL = ['t.co', 'twitter.', 'x.com', 'facebook.', 'fb.', 'instagram.', 'linkedin.', 'lnkd.in', 'snapchat.', 'tiktok.', 'youtube.', 'youtu.be', 'whatsapp.', 'wa.me', 'telegram.', 't.me', 'reddit.', 'pinterest.'];

    /**
     * AI assistants, by their sites or the tag they add to the links they show
     * (ChatGPT adds ?utm_source=chatgpt.com).
     */
    public const AI = ['chatgpt.', 'openai.', 'perplexity.', 'copilot.microsoft.', 'gemini.google.', 'claude.ai', 'deepseek.', 'meta.ai', 'grok.'];

    /** The utm_source that social apps add to links by themselves (Instagram: ig). */
    private const SOCIAL_TAGS = ['ig', 'instagram', 'facebook', 'fb', 'snapchat', 'tiktok', 'twitter', 'x', 'linkedin', 'threads', 'whatsapp', 'telegram', 'youtube', 'reddit'];

    /** @var array<string, mixed>|null What store() writes. */
    private ?array $pending = null;

    /**
     * Notes a page (or, from the heartbeat, the page the tab is still on) while the response is
     * made: the visitor's cookie and the visit's mark in the session are set now; store()
     * writes the rest.
     */
    public function notice(Request $request, ?string $path = null, bool $heartbeat = false): void
    {
        $path = '/'.trim(mb_substr($path ?? $request->path(), 0, 250), '/');
        if (! $request->hasSession() || preg_match(self::BOTS, (string) $request->userAgent()) || $path === '/admin' || str_starts_with($path, '/admin/')) {
            return;
        }

        $visitor = $this->visitorKey($request);
        $state = (array) $request->session()->get('analytics', []);
        $now = now();
        $newVisit = ! isset($state['visit'], $state['at']) || $now->timestamp - (int) $state['at'] > self::IDLE;
        $pageView = $newVisit || ! $heartbeat || ($state['path'] ?? null) !== $path;

        $request->session()->put('analytics', [
            'visit' => $newVisit ? (string) Str::uuid() : $state['visit'],
            'at' => $now->timestamp,
            'path' => $path,
        ]);

        $this->pending = [
            'visitor' => $visitor,
            'visit' => $request->session()->get('analytics.visit'),
            'new_visit' => $newVisit,
            'page_view' => $pageView,
            'path' => $path,
            'user_id' => $request->user()?->id,
            'at' => $now,
            'details' => $newVisit ? $this->details($request) : [],
        ];
    }

    /** The visit this request belongs to (its id in the session), if one is open. */
    public function currentVisit(Request $request): ?string
    {
        return $request->hasSession() ? $request->session()->get('analytics.visit') : null;
    }

    public function store(): void
    {
        if ($this->pending === null) {
            return;
        }
        $pending = $this->pending;
        $this->pending = null;
        $now = $pending['at'];

        try {
            $visitor = AnalyticsVisitor::query()->firstOrCreate(['uuid' => $pending['visitor']], ['sessions' => 0, 'first_seen_at' => $now, 'last_seen_at' => $now]);
            $signedIn = $pending['user_id'] && $visitor->user_id !== $pending['user_id'];
            $visitor->forceFill(['last_seen_at' => $now, 'user_id' => $pending['user_id'] ?? $visitor->user_id])->save();

            $visit = $pending['new_visit'] ? null : AnalyticsSession::query()->where('uuid', $pending['visit'])->first();
            if (! $visit) {
                $visit = AnalyticsSession::query()->create([
                    ...($pending['details'] ?: ['source' => 'direct', 'device' => 'desktop']),
                    'uuid' => $pending['visit'],
                    'visitor_id' => $visitor->id,
                    'user_id' => $pending['user_id'],
                    'day' => $now->copy()->timezone(config('saas.business_timezone'))->toDateString(),
                    'started_at' => $now,
                    'last_seen_at' => $now,
                    'landing_path' => $pending['path'],
                    'exit_path' => $pending['path'],
                    'returning' => $visitor->sessions > 0,
                ]);
                $visitor->increment('sessions');
            }

            // The page it was on ran until now.
            $last = AnalyticsPageView::query()->where('session_id', $visit->id)->latest('viewed_at')->latest('id')->first();
            $last?->forceFill(['seconds' => min(self::IDLE, (int) $last->viewed_at->diffInSeconds($now))])->save();
            if ($pending['page_view'] || ! $last) {
                AnalyticsPageView::query()->create(['session_id' => $visit->id, 'path' => $pending['path'], 'viewed_at' => $now]);
                $visit->page_views++;
                $visit->exit_path = $pending['path'];
            }
            $visit->forceFill([
                'last_seen_at' => $now,
                'duration' => (int) $visit->started_at->diffInSeconds($now),
                'user_id' => $pending['user_id'] ?? $visit->user_id,
            ])->save();

            // Signed in (or just signed up): their recent start journey led to an account.
            if ($signedIn) {
                AnalyticsJourney::query()->where('visitor_id', $visitor->id)->whereNull('user_id')
                    ->where('started_at', '>=', $now->copy()->subDays(7))->update(['user_id' => $pending['user_id']]);
            }
        } catch (Throwable) {
            // Statistics are a nicety: never fail a page because of them.
        }
    }

    /**
     * A step of the start journey reached (with the answers so far), from the member app.
     *
     * @param  array<string, mixed>  $answers
     */
    public function journeyStep(Request $request, string $step, array $answers): void
    {
        if (! $request->hasSession() || preg_match(self::BOTS, (string) $request->userAgent())) {
            return;
        }

        try {
            $now = now();
            $visitor = AnalyticsVisitor::query()->firstOrCreate(['uuid' => $this->visitorKey($request)], ['sessions' => 0, 'first_seen_at' => $now, 'last_seen_at' => $now]);
            $visit = ($uuid = $this->currentVisit($request)) ? AnalyticsSession::query()->where('uuid', $uuid)->first() : null;
            $journey = AnalyticsJourney::query()->where('visitor_id', $visitor->id)->whereNull('completed_at')
                ->where('last_seen_at', '>=', $now->copy()->subDay())->latest('id')->first();

            // Opening the plan again (already finished) is not a new journey.
            if (! $journey && $step === 'plan') {
                return;
            }

            $journey ??= new AnalyticsJourney([
                'visitor_id' => $visitor->id,
                'journey' => 'start',
                'started_at' => $now,
                'steps' => [],
                'country' => $visit?->country,
                'device' => $visit?->device,
                'locale' => app()->getLocale(),
            ]);

            $steps = $journey->steps ?? [];
            $lastIndex = array_key_last($steps);
            if ($lastIndex === null || $steps[$lastIndex]['step'] !== $step) {
                if ($lastIndex !== null) {
                    $steps[$lastIndex]['seconds'] = (int) min(self::IDLE, Carbon::parse($steps[$lastIndex]['at'])->diffInSeconds($now));
                }
                $steps[] = ['step' => $step, 'at' => $now->toIso8601String(), 'seconds' => 0];
            }

            $finishing = $step === 'plan' && $journey->completed_at === null;
            $journey->fill([
                'session_id' => $visit?->id ?? $journey->session_id,
                'user_id' => $request->user()?->id ?? $journey->user_id ?? $visitor->user_id,
                'last_seen_at' => $now,
                'last_step' => $step,
                'steps' => $steps,
                'answers' => $answers === [] ? $journey->answers : $answers,
                'completed_at' => $step === 'plan' ? $now : null,
            ])->save();
            if ($finishing) {
                StaffAlerts::send('staff_journey_completed', ['name' => $journey->user?->name ?? '—'], route('admin.visits.index').'#visits-journeys');
            }
        } catch (Throwable) {
            // As above.
        }
    }

    /** The visitor's random id, from its cookie, or a new one (set on the response). */
    /** The visitor's lasting id (its cookie), made now on a first visit. */
    public function visitorKey(Request $request): string
    {
        $key = (string) $request->cookie(self::COOKIE);
        if (! Str::isUuid($key)) {
            $key = $request->attributes->get(self::COOKIE) ?? (string) Str::uuid();
            $request->attributes->set(self::COOKIE, $key);
            Cookie::queue(self::COOKIE, $key, 60 * 24 * 365, null, null, null, true, false, 'lax');
        }

        return $key;
    }

    /**
     * Where a new visit came from and on what.
     *
     * @return array<string, mixed>
     */
    private function details(Request $request): array
    {
        $referrer = (string) $request->headers->get('referer');
        $host = $referrer !== '' ? Str::lower((string) parse_url($referrer, PHP_URL_HOST)) : '';
        $host = preg_replace('/^(www|m|l|lm)\./', '', $host);
        $own = preg_replace('/^www\./', '', Str::lower((string) parse_url(config('app.url'), PHP_URL_HOST)));
        if ($host === $own || $host === preg_replace('/^www\./', '', Str::lower($request->getHost()))) {
            $host = '';
        }
        $utm = fn (string $name) => filled($request->query($name)) ? mb_substr((string) $request->query($name), 0, 100) : null;
        $agent = (string) $request->userAgent();
        $country = Str::upper((string) $request->headers->get('CF-IPCountry'));

        $tag = Str::lower((string) $utm('utm_source'));

        return [
            // A campaign is a link someone tagged with a campaign name; tags apps add by themselves
            // (AI assistants, social apps) count as where the visit came from.
            'source' => match (true) {
                $utm('utm_campaign') !== null => 'campaign',
                ($tag !== '' && Str::contains($tag, self::AI)) || ($host !== '' && Str::contains($host, self::AI)) => 'ai',
                in_array($tag, self::SOCIAL_TAGS, true) || ($tag !== '' && Str::contains($tag, self::SOCIAL)) => 'social',
                $tag !== '' => 'campaign',
                $host === '' => 'direct',
                Str::contains($host, self::SEARCH) => 'search',
                Str::contains($host, self::SOCIAL) => 'social',
                default => 'referral',
            },
            'referrer_host' => $host ?: null,
            // Only web addresses: the header is the visitor's to write, and staff open it from the report.
            'referrer' => $host && preg_match('#^https?://#i', $referrer) ? mb_substr($referrer, 0, 250) : null,
            'utm_source' => $utm('utm_source'),
            'utm_medium' => $utm('utm_medium'),
            'utm_campaign' => $utm('utm_campaign'),
            'country' => preg_match('/^[A-Z]{2}$/', $country) && ! in_array($country, ['XX', 'T1'], true) ? $country : null,
            'device' => preg_match('/iPad|Tablet|Kindle|Silk/i', $agent) || (preg_match('/Android/i', $agent) && ! preg_match('/Mobile/i', $agent)) ? 'tablet'
                : (preg_match('/Mobile|iPhone|Android/i', $agent) ? 'mobile' : 'desktop'),
            'browser' => match (true) {
                (bool) preg_match('/Edg\//', $agent) => 'Edge',
                (bool) preg_match('/OPR\/|Opera/', $agent) => 'Opera',
                (bool) preg_match('/SamsungBrowser/', $agent) => 'Samsung Internet',
                (bool) preg_match('/Firefox\/|FxiOS/', $agent) => 'Firefox',
                (bool) preg_match('/Chrome\/|CriOS/', $agent) => 'Chrome',
                (bool) preg_match('/Safari\//', $agent) => 'Safari',
                default => null,
            },
            'os' => match (true) {
                (bool) preg_match('/iPhone|iPad|iPod/', $agent) => 'iOS',
                (bool) preg_match('/Android/', $agent) => 'Android',
                (bool) preg_match('/Windows/', $agent) => 'Windows',
                (bool) preg_match('/Mac OS X|Macintosh/', $agent) => 'macOS',
                (bool) preg_match('/CrOS/', $agent) => 'ChromeOS',
                (bool) preg_match('/Linux/', $agent) => 'Linux',
                default => null,
            },
            'locale' => app()->getLocale(),
            'browser_language' => preg_match('/^\s*([a-zA-Z]{2,3})/', (string) $request->headers->get('Accept-Language'), $match) ? Str::lower($match[1]) : null,
        ];
    }
}
