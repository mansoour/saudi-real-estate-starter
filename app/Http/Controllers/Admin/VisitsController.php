<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AnalyticsSession;
use App\Services\Analytics\AiReads;
use App\Services\Analytics\VisitReport;
use App\Services\Live\LiveActivity;
use App\Settings\SettingsService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * Admin → Visits: every visit to the site (overview with filters and each visit's pages), the
 * start journey (how far visitors get, where they stop, their answers), and who is on the
 * site now.
 */
class VisitsController extends Controller
{
    public function index(Request $request, VisitReport $report, SettingsService $settings, LiveActivity $activity): View
    {
        $filters = $report->filters($request);
        // One row per person, however many times they opened the start journey.
        $journeys = $report->journeyPeople($filters)->withQueryString()->fragment('visits-journeys');

        return view('admin.visits.index', [
            'filters' => $filters,
            'overview' => $report->overview($filters),
            'aiReads' => app(AiReads::class)->report(...$report->days($filters)),
            'journeyStats' => $report->journeys($filters),
            'recentVisits' => $report->visits($filters)->with(['pages', 'user'])->latest('started_at')
                ->paginate(20, ['*'], 'visits_page')->withQueryString()->fragment('visits-overview'),
            'journeys' => $journeys,
            'countries' => AnalyticsSession::query()->whereNotNull('country')->distinct()->orderBy('country')->pluck('country')->all(),
            'locales' => AnalyticsSession::query()->whereNotNull('locale')->distinct()->orderBy('locale')->pluck('locale')->all(),
            ...LiveVisitorsController::data($settings, $activity),
        ]);
    }

    /**
     * Every value of one list (countries, referring sites, pages…) for the same period and
     * filters, a page at a time.
     */
    public function breakdown(Request $request, string $breakdown, VisitReport $report): View
    {
        abort_unless(in_array($breakdown, [...VisitReport::BREAKDOWNS, 'pages'], true), 404);
        $filters = $report->filters($request);

        return view('admin.visits.breakdown', [
            'breakdown' => $breakdown,
            'filters' => $filters,
            'rows' => $report->breakdown($filters, $breakdown)->withQueryString(),
        ]);
    }
}
