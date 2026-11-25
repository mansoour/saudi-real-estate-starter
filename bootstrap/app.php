<?php

use App\Http\ApiErrorRenderer;
use App\Http\FormFailureRenderer;
use App\Http\Middleware\ApplyRuntimeSettings;
use App\Http\Middleware\EndOtherSessionsAfterPasswordChange;
use App\Http\Middleware\EnsureAdminTwoFactor;
use App\Http\Middleware\EnsureApiEmailIsVerified;
use App\Http\Middleware\EnsureFeature;
use App\Http\Middleware\EnsureSiteIsOpen;
use App\Http\Middleware\HideHiddenPages;
use App\Http\Middleware\RedirectWwwToMainHost;
use App\Http\Middleware\RejectExtensionTokens;
use App\Http\Middleware\RequireExtensionToken;
use App\Http\Middleware\RequireSupportedExtension;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetLocale;
use App\Http\Middleware\ThrottlePerRoute;
use App\Http\Middleware\TrackPresence;
use App\Support\CloudflareProxies;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Spatie\Permission\Middleware\PermissionMiddleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // The browser app on the same origin authenticates with the session cookie.
        $middleware->statefulApi();
        $middleware->throttleApi();
        // Set in the browser by the cookie notice, so it is never encrypted.
        $middleware->encryptCookies(except: ['cookie_notice']);
        // Provider webhooks carry their own signatures instead of a CSRF token.
        // Apple's sign-in answer is a cross-site POST, checked by its own nonce instead.
        $middleware->validateCsrfTokens(except: ['webhooks/*', 'auth/apple/callback']);

        // www. goes to the main host before anything else runs (one site for search engines).
        $middleware->prepend(RedirectWwwToMainHost::class);
        // The visitor's address from Cloudflare's X-Forwarded-For, and only from Cloudflare.
        $middleware->trustProxies(at: CloudflareProxies::RANGES, headers: Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_PROTO | Request::HEADER_X_FORWARDED_PORT);

        $middleware->web(prepend: [ApplyRuntimeSettings::class], append: [EndOtherSessionsAfterPasswordChange::class, SetLocale::class, SecurityHeaders::class, EnsureSiteIsOpen::class, HideHiddenPages::class, TrackPresence::class]);
        $middleware->api(prepend: [ApplyRuntimeSettings::class], append: [SetLocale::class, SecurityHeaders::class, EnsureSiteIsOpen::class]);

        // Resolve the language before authentication so 401/403 responses are localized too.
        $middleware->prependToPriorityList(before: AuthenticatesRequests::class, prepend: SetLocale::class);

        $middleware->alias([
            'permission' => PermissionMiddleware::class,
            'verified.api' => EnsureApiEmailIsVerified::class,
            'admin.mfa' => EnsureAdminTwoFactor::class,
            'token.app' => RejectExtensionTokens::class,
            'token.extension' => RequireExtensionToken::class,
            'extension.version' => RequireSupportedExtension::class,
            'feature' => EnsureFeature::class,
            // Each route keeps its own count (Laravel's shares one across routes).
            'throttle' => ThrottlePerRoute::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->render(fn (Throwable $e, Request $request) => (new ApiErrorRenderer)($e, $request));
        // A website form that fails unexpectedly goes back to the form with an alert instead of an error page.
        $exceptions->render(fn (Throwable $e, Request $request) => (new FormFailureRenderer)($e, $request));
    })->create();
