<?php

namespace App\Http\Middleware;

use App\Enums\Permission;
use App\Settings\SettingsService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The community can be switched off in Settings → Community; moderators still see it.
 */
class EnsureCommunityIsOpen
{
    public function __construct(private readonly SettingsService $settings) {}

    public function handle(Request $request, Closure $next): Response
    {
        abort_unless($this->settings->get('community.enabled') || $request->user()?->can(Permission::ForumsModerate->value), 404);

        return $next($request);
    }
}
