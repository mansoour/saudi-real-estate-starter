<?php

namespace App\Services\Live;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Daily visit totals for the admin overview: each browser session counts as one visit per
 * day (Riyadh time) and every page it opens as a page view. Bots are skipped; only the
 * day's totals are stored, nothing about the visitor.
 */
class VisitCounter
{
    private const BOTS = '/bot|crawl|spider|slurp|preview|monitor|curl|wget|python|headless|lighthouse/i';

    /** The page view noticed in this request, written by store(): [day, a new visit]. */
    private ?array $pending = null;

    /**
     * Notes a page view while the page is made (and marks the visit in the session, which is
     * saved with the page); store() writes it once the page has been sent.
     */
    public function notice(Request $request): void
    {
        if (! $request->hasSession() || preg_match(self::BOTS, (string) $request->userAgent())) {
            return;
        }

        $day = now(config('saas.business_timezone'))->toDateString();
        $newVisit = $request->session()->get('visit_counted_on') !== $day;
        if ($newVisit) {
            $request->session()->put('visit_counted_on', $day);
        }
        $this->pending = [$day, $newVisit];
    }

    public function store(): void
    {
        if ($this->pending === null) {
            return;
        }

        [$day, $newVisit] = $this->pending;
        $this->pending = null;

        try {
            $changes = ['page_views' => DB::raw('page_views + 1')] + ($newVisit ? ['visits' => DB::raw('visits + 1')] : []);
            if (DB::table('site_visits')->where('day', $day)->update($changes) === 0) {
                DB::table('site_visits')->insertOrIgnore(['day' => $day, 'visits' => 0, 'page_views' => 0]);
                DB::table('site_visits')->where('day', $day)->update($changes);
            }
        } catch (Throwable) {
            // Statistics are a nicety: never fail a page because of them.
        }
    }

    /**
     * @return array{total: int, today: int, week: int, page_views: int}
     */
    public function summary(): array
    {
        $today = now(config('saas.business_timezone'));

        return [
            'total' => (int) DB::table('site_visits')->sum('visits'),
            'today' => (int) DB::table('site_visits')->where('day', $today->toDateString())->value('visits'),
            'week' => (int) DB::table('site_visits')->where('day', '>', $today->copy()->subDays(7)->toDateString())->sum('visits'),
            'page_views' => (int) DB::table('site_visits')->sum('page_views'),
        ];
    }
}
