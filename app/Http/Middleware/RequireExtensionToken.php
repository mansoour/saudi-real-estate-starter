<?php

namespace App\Http\Middleware;

use App\Exceptions\ApiException;
use App\Extension\ExtensionPairingService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Extension endpoints accept only a paired extension's token, not a browser session.
 */
class RequireExtensionToken
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! ExtensionPairingService::isExtensionToken($request->user()?->currentAccessToken())) {
            throw new ApiException('token_scope', 403);
        }

        return $next($request);
    }
}
