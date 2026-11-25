<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * For a page's background requests (the presence heartbeat, journey steps, the activity
 * feed): a message flashed for the next page ("Saved", a new cover…) is passed on to it
 * instead of being used up here, when one of these lands between a save and its redirect.
 */
class KeepFlashMessages
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if ($request->hasSession()) {
            $request->session()->reflash();
        }

        return $response;
    }
}
