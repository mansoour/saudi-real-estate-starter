<?php

/*
 * Teezaar · Saudi Real Estate Starter
 * Copyright (c) 2026 Mansoour · https://mansoour.com · me@mansoour.com
 *
 * Please keep this copyright notice and the "Developed by Mansoour" credit in the site
 * footer. Do not remove them from the code or the pages.
 */

namespace App\Providers;

use App\Branding\Branding;
use App\Localization\LocaleRegistry;
use App\Localization\MissingTranslationRecorder;
use App\Localization\PublishedTranslationLoader;
use App\Localization\PublishedTranslations;
use App\Localization\TranslationAliases;
use App\Localization\Translator;
use App\Notifications\EmailTemplates;
use App\Services\Analytics\VisitTracker;
use App\Services\Knowledge\KnowledgeHooks;
use App\Services\Live\VisitCounter;
use App\Settings\SecretStore;
use App\Settings\SettingsService;
use App\Support\CloudStorage;
use App\Support\MemberFavorites;
use App\Support\RealEstateCatalog;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Translation\Loader;
use Illuminate\Foundation\Events\DiagnosingHealth;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Translation\Translator as BaseTranslator;
use Illuminate\Validation\Rules\Password;
use SocialiteProviders\Apple\Provider as AppleProvider;
use SocialiteProviders\Manager\SocialiteWasCalled;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Settings and branding are read on most pages: once per request instead of on every use.
        $this->app->scoped(SettingsService::class);
        $this->app->scoped(Branding::class);
        $this->app->scoped(RealEstateCatalog::class);
        $this->app->scoped(MemberFavorites::class);
        // A page view noticed while the page is made is written after it is sent (TrackPresence).
        $this->app->scoped(VisitCounter::class);
        $this->app->scoped(VisitTracker::class);

        // Laravel registers the loader only as 'translation.loader'; expose its contract for injection.
        $this->app->bind(Loader::class, fn ($app) => $app['translation.loader']);

        $this->app->singleton(LocaleRegistry::class);
        $this->app->singleton(MissingTranslationRecorder::class);
        $this->app->singleton(PublishedTranslations::class);

        // Admin-published translations layer over the lang/ files (English is never overridden).
        $this->app->extend('translation.loader', fn (Loader $files, $app) => new PublishedTranslationLoader(
            $files,
            $app->make(PublishedTranslations::class),
            (string) $app['config']->get('app.fallback_locale'),
            $app->make(TranslationAliases::class),
        ));

        // Swap in the translator that records keys falling back to English.
        $this->app->extend('translator', function (BaseTranslator $base, $app) {
            $translator = new Translator($base->getLoader(), $base->getLocale());
            $translator->setFallback($base->getFallback());

            if (config('saas.localization.record_missing')) {
                $translator->setMissingTranslationRecorder($app->make(MissingTranslationRecorder::class));
            }

            return $translator;
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Property types, cities and districts (Admin > Properties), for every view.
        View::composer('*', fn ($view) => $view->with('realEstate', app(RealEstateCatalog::class)));
        // The chat assistants' knowledge base follows its sources as they change (ADR-016).
        KnowledgeHooks::register();

        // In production every address the site writes (canonical, hreflang, sitemap, links in emails)
        // is on APP_URL, whichever host or scheme a request came in on (www., http://), so search
        // engines see one site.
        if ($this->app->isProduction() && str_starts_with((string) config('app.url'), 'https://')) {
            URL::forceRootUrl(rtrim((string) config('app.url'), '/'));
            URL::forceScheme('https');
        }

        // Sign in with Apple comes from the SocialiteProviders package.
        Event::listen(fn (SocialiteWasCalled $event) => $event->extendSocialite('apple', AppleProvider::class));

        // /up (uptime monitors) fails when the database is unreachable, not only when PHP is down.
        Event::listen(DiagnosingHealth::class, fn () => DB::select('select 1'));

        $this->app->terminating(fn () => $this->app->make(MissingTranslationRecorder::class)->flush());

        // Integration keys entered in administration (ADR-013) fill configuration.
        $this->app->make(SecretStore::class)->apply();
        // Member uploads, site pictures and a backup copy are kept on this server or on
        // Cloudflare R2, as chosen under Integrations → Storage.
        $this->app->make(CloudStorage::class)->configure();

        // Account emails use the wording set under Email templates (built-in by default), greeting the member by first name.
        VerifyEmail::toMailUsing(fn ($notifiable, string $url) => $this->app->make(EmailTemplates::class)->message('verify_email', [
            'member' => $notifiable->firstName(),
            'minutes' => (int) config('auth.verification.expire', 60),
        ], $url));
        ResetPassword::toMailUsing(fn ($notifiable, string $token) => $this->app->make(EmailTemplates::class)->message('reset_password', [
            'member' => $notifiable->firstName(),
            'minutes' => (int) config('auth.passwords.'.config('auth.defaults.passwords').'.expire', 60),
        ], url(route('password.reset', ['token' => $token, 'email' => $notifiable->getEmailForPasswordReset()], false))));

        // Password rules follow Settings → Security (read when a password is validated).
        Password::defaults(function () {
            $settings = $this->app->make(SettingsService::class);
            $rule = Password::min((int) $settings->get('security.password_min_length'));

            if ($settings->get('security.password_mixed_case')) {
                $rule->mixedCase();
            }

            if ($settings->get('security.password_numbers')) {
                $rule->numbers();
            }

            if ($settings->get('security.password_symbols')) {
                $rule->symbols();
            }

            return $rule;
        });

        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(120)->by($request->user()?->id ?: $request->ip()));
        RateLimiter::for('contact', fn (Request $request) => Limit::perHour(5)->by('contact:'.$request->ip()));
        RateLimiter::for('requests', fn (Request $request) => Limit::perHour(10)->by('requests:'.$request->ip()));
        // Second-factor codes: per account (signed in, or the sign-in waiting for its code), so guessing
        // from many addresses does not add up; plus a per-address limit.
        RateLimiter::for('admin-mfa', function (Request $request) {
            $account = $request->user()?->id ?: ($request->hasSession() ? $request->session()->get('login.two_factor.id') : null);

            return array_values(array_filter([
                $account ? Limit::perMinute(5)->by('mfa:user:'.$account) : null,
                $account ? Limit::perHour(20)->by('mfa:user-hour:'.$account) : null,
                Limit::perMinute(5)->by('mfa:ip:'.$request->ip()),
            ]));
        });
    }
}
