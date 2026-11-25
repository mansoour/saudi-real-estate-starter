<?php

namespace App\Http\Middleware;

use App\Exceptions\ApiException;
use App\Settings\SettingsService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Refuses extensions older than the oldest version staff still allow (Settings → Chrome
 * extension). The extension sends its version in X-Extension-Version; a request without it
 * comes from a version too old to send it, so it is refused too once a minimum is set.
 */
class RequireSupportedExtension
{
    public function __construct(private readonly SettingsService $settings) {}

    public function handle(Request $request, Closure $next): Response
    {
        $minimum = $this->settings->get('extension.minimum_version');
        $version = (string) $request->header('X-Extension-Version', '');

        if (filled($minimum) && (! preg_match('/^\d+\.\d+\.\d+$/', $version) || version_compare($version, $minimum, '<'))) {
            throw new ApiException('extension_outdated', 426, [
                'minimum' => $minimum,
                'store_url' => (string) $this->settings->get('extension.store_url'),
            ]);
        }

        return $next($request);
    }
}
