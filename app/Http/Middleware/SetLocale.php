<?php

namespace App\Http\Middleware;

use App\Enums\Permission;
use App\Extension\ExtensionPairingService;
use App\Localization\LocaleRegistry;
use App\Localization\LocalizedUrls;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Resolves the interface language: staff preview → a page address in a language
 * (`?lang=`, kept for the visit) → account preference → explicit session choice →
 * client header (API only) → the site's main language (Settings → Appearance). Each address
 * shows one language, as search results promise; a browser preferring another active language
 * only produces a suggestion to switch, it never switches by itself.
 */
class SetLocale
{
    public const PREVIEW_SESSION_KEY = 'locale_preview';

    public function __construct(private readonly LocaleRegistry $locales) {}

    public function handle(Request $request, Closure $next): Response
    {
        $sessionKey = config('saas.localization.session_key');
        $user = $request->user() ?? ($request->is('api/*') ? auth('sanctum')->user() : null);
        $sessionLocale = $request->hasSession() ? $request->session()->get($sessionKey) : null;
        $preview = $this->preview($request, $user);
        $addressLocale = $this->addressLocale($request);

        // Opening a page in a language (from search results, say) keeps that language for the visit.
        if ($addressLocale !== null && $request->hasSession()) {
            $request->session()->put($sessionKey, $addressLocale);
            $sessionLocale = $addressLocale;
        }

        // The Chrome extension has its own language switch: its header beats the account's language.
        $extensionLocale = $request->is('api/*') && ExtensionPairingService::isExtensionToken($user?->currentAccessToken())
            ? $request->header(config('saas.localization.header'))
            : null;

        $locale = $preview ?? collect([
            $addressLocale,
            $extensionLocale,
            $user?->locale,
            $sessionLocale,
            $request->is('api/*') ? $request->header(config('saas.localization.header')) : null,
        ])->first(fn (?string $code) => $this->locales->isActive($code))
            // The site's main language (Settings → Appearance). Not config('app.locale'):
            // App::setLocale() rewrites it, so in a long-lived process (queue worker, tests)
            // it would carry the previous request's language.
            ?? $this->defaultLocale();

        App::setLocale($locale);
        Carbon::setLocale($locale);

        $explicitChoice = $preview !== null || $addressLocale !== null || $this->locales->isActive($user?->locale) || $this->locales->isActive($sessionLocale);

        View::share('localeDirection', $this->locales->direction($locale));
        View::share('localeSuggestion', $explicitChoice ? null : $this->suggestion($request, $locale));
        View::share('localePreview', $preview);

        return $next($request);
    }

    /** The language named in a page's address (`?lang=ar`), for pages, not the API. */
    private function addressLocale(Request $request): ?string
    {
        if ($request->is('api/*') || ! $request->isMethod('GET')) {
            return null;
        }

        $code = $request->query(LocalizedUrls::PARAMETER);

        return is_string($code) && $this->locales->isActive($code) ? $code : null;
    }

    private function defaultLocale(): string
    {
        return app(LocalizedUrls::class)->defaultLocale();
    }

    /**
     * Translation staff may view the site in a not-yet-active language.
     */
    private function preview(Request $request, mixed $user): ?string
    {
        if (! $request->hasSession() || $user === null) {
            return null;
        }

        $code = $request->session()->get(self::PREVIEW_SESSION_KEY);

        return $code !== null && $this->locales->find($code) !== null && $user->can(Permission::TranslationsEdit->value)
            ? $code
            : null;
    }

    private function suggestion(Request $request, string $current): ?string
    {
        if (! $request->isMethod('GET') || $request->is('api/*')) {
            return null;
        }

        $preferred = $request->getPreferredLanguage($this->locales->codes());

        return $preferred !== null && $preferred !== $current ? $preferred : null;
    }
}
