<?php

namespace App\Http\Controllers;

use App\Billing\FeatureUsage;
use App\Branding\Branding;
use App\Branding\SiteMenu;
use App\Localization\CatalogService;
use App\Localization\LocaleRegistry;
use App\Models\Partner;
use App\Security\Recaptcha;
use App\Services\Auth\SocialProviders;
use App\Settings\SettingsService;
use App\Support\AppPageSeo;
use App\Support\SitePages;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\App;

/**
 * Serves the Vue member app for every /app/* route. The app then talks to /api/v1 only;
 * this page carries just enough bootstrap data to start.
 */
class AppShellController extends Controller
{
    public function __invoke(LocaleRegistry $locales, CatalogService $catalogs, Branding $branding, SettingsService $settings, AppPageSeo $seo): Response
    {
        $path = trim((string) request()->route('path'), '/');
        $pageSeo = $seo->for($path);
        $locale = App::getLocale();
        $pages = app(SitePages::class);

        return response()->view('app-shell', [
            // Search engines' view of the app's public pages (the start page).
            'seo' => $pageSeo,
            'bootstrap' => [
                'brand' => [
                    'names' => (object) array_filter($branding->all()['name']),
                    'logoUrl' => $branding->logoUrl(),
                    // [width, height] in pixels, so the header keeps the logo's place before it loads.
                    'logoSize' => $branding->logoSize(),
                ],
                'registrationOpen' => (bool) $settings->get('security.registration_open'),
                // New accounts start on the free plan's one-month trial (said on the sign-up form).
                'freeTrial' => app(FeatureUsage::class)->newAccountsStartWithTrial(),
                'freeTrialDays' => (int) app(SettingsService::class)->get('trials.free_days'),
                // Continue with Google / Apple: the providers whose keys are set.
                'socialLogin' => collect(app(SocialProviders::class)->enabled())->mapWithKeys(fn (string $provider) => [$provider => route('social.redirect', $provider)])->all(),
                'aiDisclaimer' => (bool) $settings->get('ai.disclaimer'),
                // The sign-up form at the end of onboarding needs the reCAPTCHA key when it is on.
                'recaptchaRegister' => app(Recaptcha::class)->enabledFor('register') ? app(Recaptcha::class)->siteKey() : null,
                'locale' => $locale,
                'fallbackLocale' => config('app.fallback_locale'),
                'direction' => $locales->direction($locale),
                'catalogVersion' => $catalogs->version($locale),
                'locales' => array_values(array_map(
                    fn (array $l) => ['code' => $l['code'], 'nativeName' => $l['native_name'], 'direction' => $l['direction']],
                    $locales->active(),
                )),
                // The site menu (Admin → Pages → Site menu), with each item's name in every language.
                'siteMenu' => array_map(
                    fn (array $item) => array_intersect_key($item, array_flip(['kind', 'key', 'url', 'labels', 'external'])),
                    app(SiteMenu::class)->items(array_column($locales->active(), 'code')),
                ),
                'apiBase' => '/api/v1',
                'assetBase' => asset('/'),
                'urls' => [
                    'home' => route('home'),
                    'login' => route('login'),
                    'register' => route('register'),
                    'logout' => route('logout'),
                    'account' => route('profile.edit'),
                    'admin' => route('admin.dashboard'),
                    // Pages hidden under Admin → Pages have no address, so the app leaves their links out.
                    'help' => $pages->url('help'),
                    'community' => $pages->url('community'),
                    'notifications' => route('notifications.index'),
                    'billing' => route('billing.index'),
                    'usage' => route('usage.index'),
                    // Only for members in the partner program.
                    'partners' => auth()->check() && Partner::query()->where('user_id', auth()->id())->exists() ? route('partners.dashboard') : null,
                    // The extension's Chrome Web Store page (Settings → Chrome extension), when set.
                    'extension_store' => $settings->get('extension.store_url'),
                    'privacy' => route('privacy'),
                    'terms' => route('terms'),
                    'pricing' => route('pricing'),
                    'about' => $pages->url('about'),
                    'blog' => $pages->url('blog'),
                ],
            ],
        ]);
    }
}
