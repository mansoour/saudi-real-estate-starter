<?php

namespace App\Http\Middleware;

use App\Exceptions\ApiException;
use App\Extension\ExtensionPairingService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Extension tokens are scoped to the extension endpoints. On every other API route
 * they are refused, so a paired extension cannot edit records, approve new pairings
 * or list devices.
 */
class RejectExtensionTokens
{
    public function handle(Request $request, Closure $next): Response
    {
        if (ExtensionPairingService::isExtensionToken($request->user()?->currentAccessToken())) {
            throw new ApiException('token_scope', 403);
        }

        return $next($request);
    }
}
