<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Auth\SessionGuard;
use Illuminate\Session\Middleware\AuthenticateSession;
use Symfony\Component\HttpFoundation\Response;

/**
 * A changed or reset password ends the account's other sessions on their next request; the
 * session that made the change stays signed in (Laravel's AuthenticateSession). Only for
 * sign-ins kept in the session: a request authenticated by a token has no session to end.
 */
class EndOtherSessionsAfterPasswordChange extends AuthenticateSession
{
    public function handle($request, Closure $next): Response
    {
        if (! $this->auth->guard() instanceof SessionGuard) {
            return $next($request);
        }

        return parent::handle($request, $next);
    }
}
