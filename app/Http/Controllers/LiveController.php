<?php

namespace App\Http\Controllers;

use App\Services\Analytics\VisitTracker;
use App\Services\Live\LiveActivity;
use App\Services\Live\PresenceTracker;
use App\Settings\SettingsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;

/**
 * The browser's side of the live features and visit statistics: a heartbeat with the page it
 * is on (also after in-app navigation), and the recent-activity
 * feed for the live cards.
 */
class LiveController extends Controller
{
    public function ping(Request $request, PresenceTracker $presence, VisitTracker $analytics): Response
    {
        $data = $request->validate(['path' => ['required', 'string', 'max:250', 'starts_with:/']]);
        // A new page in the app, or the same page still open (the visit's length).
        $analytics->notice($request, $data['path'], heartbeat: true);
        $analytics->store();
        $presence->record($request, $data['path']);

        return response()->noContent();
    }

    /**
     * What happened since the page last asked (never before it opened), and, when sample cards
     * are on, what they can say and the properties to name.
     */
    public function activity(Request $request, LiveActivity $activity, SettingsService $settings): JsonResponse
    {
        $real = (bool) $settings->get('engagement.activity_cards');
        $samples = (bool) $settings->get('engagement.activity_samples');
        $first = (bool) $settings->get('engagement.first_card');
        abort_unless($real || $samples || $first, 404);

        $since = $request->validate(['since' => ['nullable', 'date']])['since'] ?? null;
        $events = $real && $since ? $activity->since(Carbon::parse($since), (array) $settings->get('engagement.activity_types')) : [];

        return response()->json([
            'now' => now()->toIso8601String(),
            'data' => array_map(fn (array $event) => [
                'text' => __('ui.live.'.$event['type'], ['name' => $event['name']]),
                'type' => $event['type'],
            ], $events),
            // What a sample card is made of, also for a new visitor's first card.
            'samples' => $samples || $first ? [
                'texts' => array_combine(LiveActivity::SAMPLE_TYPES, array_map(fn (string $type): string => __('ui.live.'.$type, ['name' => ':name']), LiveActivity::SAMPLE_TYPES)),
                'names' => $activity->sampleNames(),
            ] : null,
        ]);
    }
}
