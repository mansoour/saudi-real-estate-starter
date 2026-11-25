<?php

namespace App\Http\Middleware;

use App\Settings\SettingsService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Applies settings that shape every request: the session length (Settings → Security),
 * set before the session starts so idle sessions end after that many minutes, and the
 * values every page template needs (sign-up open, light/dark themes).
 */
class ApplyRuntimeSettings
{
    public function __construct(private readonly SettingsService $settings) {}

    public function handle(Request $request, Closure $next): Response
    {
        config(['session.lifetime' => (int) $this->settings->get('security.session_lifetime_minutes')]);

        View::share('registrationOpen', (bool) $this->settings->get('security.registration_open'));
        View::share('theme', $this->theme());

        return $next($request);
    }

    /**
     * @return array{switchable: bool, default: string}
     */
    private function theme(): array
    {
        $switchable = (bool) $this->settings->get('appearance.dark_mode');

        return ['switchable' => $switchable, 'default' => $switchable ? (string) $this->settings->get('appearance.default_theme') : 'light'];
    }
}
