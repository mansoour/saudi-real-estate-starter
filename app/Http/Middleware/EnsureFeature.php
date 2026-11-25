<?php

namespace App\Http\Middleware;

use App\Billing\Entitlements;
use App\Exceptions\ApiException;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * `feature:{code}`: the feature must be switched on and, for a signed-in member, in their
 * plan. The API answers `feature_unavailable`; a page form goes back with the message.
 */
class EnsureFeature
{
    public function __construct(private readonly Entitlements $entitlements) {}

    public function handle(Request $request, Closure $next, string $feature): Response
    {
        if ($this->entitlements->allows($request->user(), $feature)) {
            return $next($request);
        }

        if ($request->is('api/*') || $request->expectsJson()) {
            throw new ApiException('feature_unavailable', 403, ['feature' => $feature]);
        }

        abort_if($request->isMethodSafe(), 403, __('errors.feature_unavailable'));

        return back()->withInput()->with('feature_unavailable', $feature);
    }
}
