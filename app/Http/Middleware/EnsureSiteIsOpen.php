<?php

namespace App\Http\Middleware;

use App\Enums\Permission;
use App\Exceptions\ApiException;
use App\Settings\SettingsService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Maintenance mode from Settings → Maintenance: visitors and members see the maintenance
 * page (or the `maintenance` API error); staff keep working, and the pages they need to
 * sign in, plus webhooks and health checks, stay open.
 */
class EnsureSiteIsOpen
{
    /** Paths that stay reachable for everyone during maintenance. */
    private const OPEN = [
        'login', 'logout', 'two-factor-challenge', 'forgot-password', 'reset-password', 'reset-password/*',
        'locale', 'up', 'webhooks/*', 'media/*', 'admin', 'admin/*', 'sanctum/*',
    ];

    public function __construct(private readonly SettingsService $settings) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->settings->get('maintenance.enabled') || $request->is(...self::OPEN) || $request->user()?->can(Permission::AdminAccess->value)) {
            return $next($request);
        }

        if ($request->is('api/*') || $request->expectsJson()) {
            throw new ApiException('maintenance', status: 503);
        }

        return response()->view('errors.maintenance', ['message' => $this->message()], 503)->header('Retry-After', '3600');
    }

    private function message(): string
    {
        $messages = (array) $this->settings->get('maintenance.message');

        return $messages[app()->getLocale()] ?? $messages[config('app.fallback_locale')] ?? __('ui.maintenance.text');
    }
}
