<?php

namespace App\Http\Middleware;

use App\Settings\SettingsService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * When Settings → Security requires it (default from SAAS_ADMIN_TWO_FACTOR), administration needs two-factor
 * sign-in: staff without an authenticator are sent to set one up, and each session must
 * pass the code step once (at sign-in, or here).
 */
class EnsureAdminTwoFactor
{
    public const SESSION_KEY = 'admin_mfa.passed_for';

    public function __construct(private readonly SettingsService $settings) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $this->settings->get('security.admin_two_factor_required')) {
            return $next($request);
        }

        if (! $user->hasTwoFactorEnabled()) {
            return redirect()->guest(route('admin.mfa.setup'));
        }

        if ($request->session()->get(self::SESSION_KEY) !== $user->getKey()) {
            return redirect()->guest(route('admin.mfa.challenge'));
        }

        return $next($request);
    }
}
