<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SitePresence;
use App\Services\Live\LiveActivity;
use App\Settings\SettingsService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Who is on the site right now, which page they are on and for how long, their country and
 * where they came from, plus recent activity (Admin → Visits → Live). The list refreshes
 * itself every few seconds from here.
 */
class LiveVisitorsController extends Controller
{
    public function index(Request $request, SettingsService $settings, LiveActivity $activity): View|RedirectResponse
    {
        if (! $request->boolean('fragment')) {
            return redirect()->to(route('admin.visits.index').'#visits-live');
        }

        return view('admin.live._visitors', self::data($settings, $activity));
    }

    /**
     * @return array<string, mixed>
     */
    public static function data(SettingsService $settings, LiveActivity $activity): array
    {
        $visitors = SitePresence::query()->online()->with('user.memberProfile', 'user.roles', 'visit')->latest('last_seen_at')->limit(300)->get();

        return [
            'enabled' => (bool) $settings->get('engagement.live_visitors'),
            'visitors' => $visitors,
            'counts' => [
                'online' => $visitors->count(),
                'members' => $visitors->whereNotNull('user_id')->count(),
                'guests' => $visitors->whereNull('user_id')->count(),
                'mobile' => $visitors->where('device', 'mobile')->count(),
                'today' => SitePresence::query()->where('last_seen_at', '>=', now()->startOfDay())->count(),
            ],
            'pages' => $visitors->groupBy('path')->map->count()->sortDesc()->take(8),
            'activity' => $activity->recent(),
        ];
    }
}
