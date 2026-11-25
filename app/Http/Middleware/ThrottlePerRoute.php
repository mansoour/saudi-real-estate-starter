<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;

/**
 * "throttle:5,1" with its own count for each route. Laravel's version counts one member (or one
 * address) across every route that uses it, so pages that poll in the background (presence,
 * previews) used up a small limit elsewhere: the data export answered "too many requests" on the
 * first try. Named limiters (login, the API) keep their own keys and are unaffected.
 */
class ThrottlePerRoute extends ThrottleRequests
{
    /**
     * @param  Request  $request
     */
    protected function resolveRequestSignature($request): string
    {
        $route = $request->route();

        return sha1(parent::resolveRequestSignature($request).'|'.($route?->getName() ?? $request->method().' '.$route?->uri()));
    }
}
