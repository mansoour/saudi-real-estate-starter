<?php

namespace App\Http\Middleware;

use App\Services\Analytics\AiReads;
use App\Services\Analytics\VisitTracker;
use App\Services\Live\PresenceTracker;
use App\Services\Live\VisitCounter;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Notes the page each visitor opens, counts the visit and records it for Admin → Visits (GET
 * pages only; not media, webhooks or the API), and the pages AI assistants read (AiReads). The database is written after the page has been sent, so the
 * visitor never waits for it; only the visit's mark in the session is set before.
 */
class TrackPresence
{
    public function __construct(private readonly PresenceTracker $presence, private readonly VisitCounter $visits, private readonly VisitTracker $analytics, private readonly AiReads $aiReads) {}

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if ($this->counts($request, $response)) {
            $this->visits->notice($request);
            $this->analytics->notice($request);
        }

        return $response;
    }

    public function terminate(Request $request, Response $response): void
    {
        if ($this->counts($request, $response)) {
            $this->analytics->store();
            $this->aiReads->record($request);
            $this->presence->record($request);
            $this->visits->store();
        }
    }

    private function counts(Request $request, Response $response): bool
    {
        return $request->isMethod('GET') && ! $request->ajax() && ! $request->is('media/*', 'up', 'webhooks/*', 'live/*', 'reset-password/*', 'newsletter/confirm/*', 'newsletter/unsubscribe/*') && $response->getStatusCode() === 200;
    }
}
