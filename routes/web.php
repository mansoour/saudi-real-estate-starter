<?php

use App\Billing\Payments\PaymobClient;
use App\Branding\Homepage;
use App\Enums\Permission;
use App\Http\Controllers\AboutPageController;
use App\Http\Controllers\Account\ContactChangeController;
use App\Http\Controllers\AccountPageController;
use App\Http\Controllers\Admin\AiCostController;
use App\Http\Controllers\Admin\AnnouncementController;
use App\Http\Controllers\Admin\AuditLogController;
use App\Http\Controllers\Admin\BlogCategoryController;
use App\Http\Controllers\Admin\BlogCommentController;
use App\Http\Controllers\Admin\BlogIdeaController;
use App\Http\Controllers\Admin\BlogPostController;
use App\Http\Controllers\Admin\BlogTransferController;
use App\Http\Controllers\Admin\BrandingController;
use App\Http\Controllers\Admin\CampaignLinkController;
use App\Http\Controllers\Admin\ChatAnswerController;
use App\Http\Controllers\Admin\ChatChannelController;
use App\Http\Controllers\Admin\ChatContactController;
use App\Http\Controllers\Admin\ChatInboxController;
use App\Http\Controllers\Admin\CityController;
use App\Http\Controllers\Admin\CityController as AdminCityController;
use App\Http\Controllers\Admin\CoverStudioController;
use App\Http\Controllers\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Admin\EmailLogController;
use App\Http\Controllers\Admin\EmailTemplateController;
use App\Http\Controllers\Admin\FaqController;
use App\Http\Controllers\Admin\FeatureController;
use App\Http\Controllers\Admin\FooterController;
use App\Http\Controllers\Admin\HealthController;
use App\Http\Controllers\Admin\HeroController;
use App\Http\Controllers\Admin\HomepageController as AdminHomepageController;
use App\Http\Controllers\Admin\IntegrationsController;
use App\Http\Controllers\Admin\KnowledgeController;
use App\Http\Controllers\Admin\KnowledgeLearnController;
use App\Http\Controllers\Admin\LiveVisitorsController;
use App\Http\Controllers\Admin\LocaleManagementController;
use App\Http\Controllers\Admin\MemberController;
use App\Http\Controllers\Admin\NewsletterAdminController;
use App\Http\Controllers\Admin\PageController as AdminPageController;
use App\Http\Controllers\Admin\PartnerController as AdminPartnerController;
use App\Http\Controllers\Admin\PaymentAccountController;
use App\Http\Controllers\Admin\PaymentController as AdminPaymentController;
use App\Http\Controllers\Admin\PropertyController as AdminPropertyController;
use App\Http\Controllers\Admin\PropertyRequestController as AdminPropertyRequestController;
use App\Http\Controllers\Admin\PropertyTypeController as AdminPropertyTypeController;
use App\Http\Controllers\Admin\ReferralStatsController;
use App\Http\Controllers\Admin\RequestFormController as AdminRequestFormController;
use App\Http\Controllers\Admin\RoleController;
use App\Http\Controllers\Admin\SettingsController;
use App\Http\Controllers\Admin\SiteMenuController;
use App\Http\Controllers\Admin\SiteNoticeController;
use App\Http\Controllers\Admin\StaffAlertController;
use App\Http\Controllers\Admin\Store\CouponController as AdminCouponController;
use App\Http\Controllers\Admin\Store\InventoryController as AdminInventoryController;
use App\Http\Controllers\Admin\Store\OrderController as AdminOrderController;
use App\Http\Controllers\Admin\Store\OrderRequestController as AdminOrderRequestController;
use App\Http\Controllers\Admin\Store\ProductController as AdminProductController;
use App\Http\Controllers\Admin\Store\ProductImportController as AdminProductImportController;
use App\Http\Controllers\Admin\Store\ProductPartsController as AdminProductPartsController;
use App\Http\Controllers\Admin\Store\ProductReviewController as AdminProductReviewController;
use App\Http\Controllers\Admin\Store\SalesController as AdminSalesController;
use App\Http\Controllers\Admin\Store\ShippingController as AdminShippingController;
use App\Http\Controllers\Admin\Store\StoreBrandController as AdminStoreBrandController;
use App\Http\Controllers\Admin\Store\StoreCategoryController as AdminStoreCategoryController;
use App\Http\Controllers\Admin\Store\StoreSettingsController as AdminStoreSettingsController;
use App\Http\Controllers\Admin\StudioController;
use App\Http\Controllers\Admin\StylingController;
use App\Http\Controllers\Admin\SupportInboxController;
use App\Http\Controllers\Admin\TelegramBotController;
use App\Http\Controllers\Admin\TelegramChatController;
use App\Http\Controllers\Admin\TelegramMessageController;
use App\Http\Controllers\Admin\TestimonialController;
use App\Http\Controllers\Admin\TranslationController;
use App\Http\Controllers\Admin\TwoFactorController;
use App\Http\Controllers\Admin\VisitsController;
use App\Http\Controllers\AppShellController;
use App\Http\Controllers\Auth\SocialLoginController;
use App\Http\Controllers\BlogController;
use App\Http\Controllers\BrandingMediaController;
use App\Http\Controllers\CityPageController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\CustomRequestFormController;
use App\Http\Controllers\DataExportController;
use App\Http\Controllers\FavoriteController;
use App\Http\Controllers\HeroImageController;
use App\Http\Controllers\HomePageController;
use App\Http\Controllers\LiveController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\MemberProfileController;
use App\Http\Controllers\NewsletterController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PartnerProgramController;
use App\Http\Controllers\PaymobWebhookController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\PropertyController;
use App\Http\Controllers\PropertyRequestController;
use App\Http\Controllers\PublicPageController;
use App\Http\Controllers\ResendWebhookController;
use App\Http\Controllers\ReviewController;
use App\Http\Controllers\ShareImageController;
use App\Http\Controllers\SitemapController;
use App\Http\Controllers\Store\AddressController;
use App\Http\Controllers\Store\CartController;
use App\Http\Controllers\Store\CheckoutController as StoreCheckoutController;
use App\Http\Controllers\Store\DownloadController;
use App\Http\Controllers\Store\OrderController;
use App\Http\Controllers\Store\ProductReviewController;
use App\Http\Controllers\Store\ShopController;
use App\Http\Controllers\Store\WishlistController;
use App\Http\Controllers\TabbyWebhookController;
use App\Http\Controllers\TamaraWebhookController;
use App\Http\Controllers\TelegramAccountController;
use App\Http\Controllers\TelegramWebhookController;
use App\Http\Controllers\TuwaiqPayWebhookController;
use App\Http\Controllers\TwoFactorSettingsController;
use App\Http\Controllers\WhatsAppAccountController;
use App\Http\Controllers\YCloudWebhookController;
use App\Http\Middleware\KeepFlashMessages;
use App\Settings\SecretStore;
use Illuminate\Support\Facades\Route;

Route::get('/', HomePageController::class)->name('home');
Route::get('/sitemap.xml', [SitemapController::class, 'sitemap'])->name('sitemap');
Route::get('/robots.txt', [SitemapController::class, 'robots'])->name('robots');
Route::get('/indexnow-key.txt', [SitemapController::class, 'indexNowKey'])->name('indexnow.key');
Route::get('/about', AboutPageController::class)->name('about');
// The former "How it works" page is now a section of About us.
Route::permanentRedirect('/how-it-works', '/about#how-it-works')->name('how-it-works');
// The partner program: shared by link only (not in menus; kept out of search results).
Route::get('/partners', [PartnerProgramController::class, 'show'])->name('partners.show');
// A campaign link's short address (Members → Campaign links).
Route::get('/go/{slug}', [CampaignLinkController::class, 'go'])->where('slug', '[a-z0-9][a-z0-9_.-]{0,39}')->middleware('throttle:120,1')->name('campaign-links.go');
Route::get('/p/{code}', [PartnerProgramController::class, 'link'])->where('code', '[A-Za-z0-9_-]{3,40}')->middleware('throttle:60,1')->name('partners.link');
Route::get('/help', PublicPageController::class)->defaults('slug', 'help')->name('help');
Route::get('/privacy', PublicPageController::class)->defaults('slug', 'privacy')->name('privacy');
Route::get('/terms', PublicPageController::class)->defaults('slug', 'terms')->name('terms');
Route::get('/refunds', PublicPageController::class)->defaults('slug', 'refunds')->name('refunds');
Route::get('/cookies', PublicPageController::class)->defaults('slug', 'cookies')->name('cookies');
Route::get('/pages/{slug}', PublicPageController::class)->where('slug', '[a-z0-9-]+')->name('pages.show');
Route::get('/blog', [BlogController::class, 'index'])->name('blog.index');
Route::get('/blog/posts', [BlogController::class, 'posts'])->name('blog.posts');
Route::get('/blog/categories', [BlogController::class, 'categories'])->name('blog.categories');
Route::get('/blog/category/{slug}', [BlogController::class, 'category'])->where('slug', '[a-z0-9-]+')->name('blog.category');
Route::post('/blog/{post}/comments', [BlogController::class, 'comment'])->whereNumber('post')->middleware('throttle:5,1')->name('blog.comments.store');
Route::get('/blog/{slug}', [BlogController::class, 'show'])->where('slug', '[^/]+')->name('blog.show');
Route::get('/contact', [ContactController::class, 'show'])->name('contact');
Route::post('/contact', [ContactController::class, 'store'])->middleware('throttle:contact')->name('contact.store');

// Reviews: everyone reads them; members write one (approved by staff before it shows).
Route::get('/reviews', [ReviewController::class, 'index'])->name('reviews.index');
Route::middleware(['auth', 'verified'])->group(function () {
    Route::post('/reviews', [ReviewController::class, 'store'])->middleware('throttle:6,1')->name('reviews.store');
    Route::delete('/reviews', [ReviewController::class, 'destroy'])->name('reviews.destroy');
});

// The shop (Store → Settings switches it off; its pages are then hidden like any other).
// Properties: all, for sale, for rent (as cards or on a map), and each property's page.
Route::get('/properties', [PropertyController::class, 'index'])->name('properties.index');
Route::get('/for-sale', [PropertyController::class, 'sale'])->name('properties.sale');
Route::get('/for-rent', [PropertyController::class, 'rent'])->name('properties.rent');
Route::get('/properties/{property:slug}', [PropertyController::class, 'show'])->where('property', '[a-z0-9-]+')->name('properties.show');
Route::get('/media/properties/{image}/{file}', [PropertyController::class, 'image'])->whereNumber('image')->name('media.property-image');
Route::get('/cities', [CityPageController::class, 'index'])->name('cities.index');
Route::get('/cities/{city}', [CityPageController::class, 'show'])->where('city', '[a-z][a-z0-9_]*')->name('cities.show');
Route::get('/cities/{city}/{district}', [CityPageController::class, 'district'])->where(['city' => '[a-z][a-z0-9_]*', 'district' => '[a-z][a-z0-9_]*'])->name('cities.district');
Route::get('/media/cities/{city}', [CityController::class, 'image'])->whereNumber('city')->name('media.city');
Route::post('/properties/{property:slug}/favorite', [FavoriteController::class, 'toggle'])->where('property', '[a-z0-9-]+')->middleware(['auth', 'throttle:60,1'])->name('properties.favorite');
// Forms staff added (Admin > Properties > Request forms).
Route::get('/forms/{key}', [CustomRequestFormController::class, 'show'])->where('key', '[a-z0-9-]+')->name('forms.show');
Route::post('/forms/{key}', [CustomRequestFormController::class, 'store'])->where('key', '[a-z0-9-]+')->middleware('throttle:requests')->name('forms.store');
Route::get('/requests/{request}/payment', [PropertyRequestController::class, 'payment'])->whereNumber('request')->middleware('signed')->name('requests.payment');
Route::post('/requests/{request}/payment', [PropertyRequestController::class, 'receipt'])->whereNumber('request')->middleware(['signed', 'throttle:10,1'])->name('requests.payment.receipt');
Route::post('/properties/{property:slug}/requests', [PropertyRequestController::class, 'storeForProperty'])->where('property', '[a-z0-9-]+')->middleware('throttle:requests')->name('properties.requests.store');
// Requests from visitors (App\Services\Properties\PropertyRequests), each to Admin > Requests.
foreach (['wanted' => '/request-property', 'listing' => '/list-your-property', 'valuation' => '/valuation-request'] as $requestKind => $requestPath) {
    Route::get($requestPath, [PropertyRequestController::class, 'create'])->defaults('kind', $requestKind)->name("requests.{$requestKind}");
    Route::post($requestPath, [PropertyRequestController::class, 'store'])->defaults('kind', $requestKind)->middleware('throttle:requests')->name("requests.{$requestKind}.store");
}
Route::get('/shop', [ShopController::class, 'index'])->name('shop.index');
Route::get('/shop/category/{slug}', [ShopController::class, 'category'])->where('slug', '[a-z0-9-]+')->name('shop.category');
Route::get('/shop/brand/{slug}', [ShopController::class, 'brand'])->where('slug', '[a-z0-9-]+')->name('shop.brand');
Route::get('/shop/{slug}', [ShopController::class, 'product'])->where('slug', '[a-z0-9-]+')->name('shop.product');
Route::post('/shop/{product}/reviews', [ProductReviewController::class, 'store'])->whereNumber('product')->middleware(['auth', 'verified', 'throttle:6,1'])->name('shop.reviews.store');
Route::get('/media/products/{image}/{file}', [ShopController::class, 'image'])->whereNumber('image')->name('media.product-image');
Route::get('/media/categories/{category}', [ShopController::class, 'categoryImage'])->whereNumber('category')->name('media.store-category');
Route::get('/media/brands/{brand}', [ShopController::class, 'brandLogo'])->whereNumber('brand')->name('media.store-brand');
Route::prefix('cart')->name('cart.')->controller(CartController::class)->group(function () {
    Route::get('/', 'show')->name('show');
    Route::post('/items', 'add')->middleware('throttle:60,1')->name('add');
    Route::patch('/items/{item}', 'update')->whereNumber('item')->name('update');
    Route::delete('/items/{item}', 'remove')->whereNumber('item')->name('remove');
    Route::post('/coupon', 'applyCoupon')->middleware('throttle:20,1')->name('coupon');
    Route::delete('/coupon', 'removeCoupon')->name('coupon.remove');
});
Route::get('/cart/checkout', [StoreCheckoutController::class, 'show'])->name('store.checkout');
Route::post('/cart/checkout/quote', [StoreCheckoutController::class, 'quote'])->middleware('throttle:120,1')->name('store.checkout.quote');
Route::post('/cart/checkout', [StoreCheckoutController::class, 'place'])->middleware('throttle:10,1')->name('store.checkout.place');
// An order's own page: by its link (with its key) or, for members, from their account.
Route::get('/orders/track', [OrderController::class, 'trackForm'])->name('orders.track');
Route::post('/orders/track', [OrderController::class, 'track'])->middleware('throttle:10,1')->name('orders.track.find');
Route::prefix('orders/{order}')->name('orders.')->controller(OrderController::class)->where(['order' => '[0-9]+'])->group(function () {
    Route::get('/', 'show')->name('show');
    Route::get('/paid', 'paid')->name('paid');
    Route::post('/pay', 'pay')->middleware('throttle:10,1')->name('pay');
    Route::post('/receipt', 'receipt')->middleware('throttle:10,1')->name('receipt');
    Route::post('/requests', 'request')->middleware('throttle:5,1')->name('request');
    Route::get('/invoice', 'invoice')->name('invoice');
});
Route::get('/downloads/{token}', DownloadController::class)->where('token', '[A-Za-z0-9]{48}')->middleware('throttle:30,1')->name('downloads.show');

// The newsletter, for members and visitors alike; the token links come from its emails.
Route::get('/newsletter', [NewsletterController::class, 'show'])->name('newsletter.show');
Route::post('/newsletter', [NewsletterController::class, 'subscribe'])->middleware('throttle:5,1')->name('newsletter.subscribe');
Route::get('/newsletter/confirm/{token}', [NewsletterController::class, 'confirm'])->where('token', '[A-Za-z0-9]{40,64}')->name('newsletter.confirm');
Route::get('/newsletter/unsubscribe/{token}', [NewsletterController::class, 'unsubscribeForm'])->where('token', '[A-Za-z0-9]{40,64}')->name('newsletter.unsubscribe');
Route::post('/newsletter/unsubscribe/{token}', [NewsletterController::class, 'unsubscribe'])->where('token', '[A-Za-z0-9]{40,64}')->name('newsletter.unsubscribe.store');

Route::post('/locale', [LocaleController::class, 'update'])->name('locale.update');
// The link-preview picture made from the current logo (versioned by the logo).
Route::get('/media/branding/share.png', ShareImageController::class)->name('branding.share-image');
Route::get('/media/branding/{kind}', BrandingMediaController::class)->whereIn('kind', ['logo', 'logo_en', 'favicon', 'login_bg', 'register_bg'])->name('media.branding');
Route::get('/media/avatars/{user}', [MemberProfileController::class, 'avatar'])->name('media.avatar');
Route::post('/live/ping', [LiveController::class, 'ping'])->middleware(['throttle:30,1', KeepFlashMessages::class])->name('live.ping');
Route::post('/live/journey', [LiveController::class, 'journey'])->middleware(['throttle:60,1', KeepFlashMessages::class])->name('live.journey');
Route::get('/live/activity', [LiveController::class, 'activity'])->middleware(['throttle:30,1', KeepFlashMessages::class])->name('live.activity');
Route::get('/media/testimonials/{testimonial}', [TestimonialController::class, 'photo'])->name('media.testimonial');
Route::get('/media/footer/{file}', [FooterController::class, 'image'])->where('file', '[a-z0-9]{24}\.(png|jpg|webp|svg)')->name('media.footer');
Route::get('/media/homepage-final/{file}', [AdminHomepageController::class, 'finalBackground'])->where('file', '[a-z0-9]{24}\.(png|jpg|webp)')->name('media.homepage-final');
Route::get('/media/homepage/{section}/{file}', [AdminHomepageController::class, 'image'])
    ->whereIn('section', Homepage::IMAGE_SECTIONS)->where('file', '[a-z0-9]{24}\.(png|jpg|webp)')->name('media.homepage-image');
Route::get('/media/homepage-banner/{locale}/{file}', [AdminHomepageController::class, 'banner'])
    ->whereIn('locale', ['ar', 'en'])->where('file', '[a-z0-9]{24}\.(png|jpg|webp)')->name('media.homepage-banner');
Route::get('/media/hero/{file}', HeroImageController::class)->where('file', '[a-z0-9]{16}\.(png|webp|jpg)')->name('media.hero');
Route::get('/media/blog/{post}', [BlogController::class, 'cover'])->name('media.blog-cover');

Route::post('/webhooks/resend', ResendWebhookController::class)->middleware('throttle:120,1')->name('webhooks.resend');
Route::post('/webhooks/ycloud', YCloudWebhookController::class)->middleware('throttle:600,1')->name('webhooks.ycloud');
Route::post('/webhooks/telegram/{bot}', TelegramWebhookController::class)->whereNumber('bot')->middleware('throttle:600,1')->name('webhooks.telegram');
// Apple's domain verification for Apple Pay on our own payment page (Admin → Integrations → Paymob).
Route::get('/.well-known/apple-developer-merchantid-domain-association', function (PaymobClient $paymob) {
    $file = $paymob->appleDomainFile();
    abort_if($file === null, 404);

    return response($file, 200, ['Content-Type' => 'text/plain; charset=UTF-8', 'Cache-Control' => 'public, max-age=3600']);
})->name('apple-pay.domain');
Route::post('/webhooks/paymob', PaymobWebhookController::class)->middleware('throttle:120,1')->name('webhooks.paymob');
Route::post('/webhooks/tabby', TabbyWebhookController::class)->middleware('throttle:120,1')->name('webhooks.tabby');
Route::post('/webhooks/tamara', TamaraWebhookController::class)->middleware('throttle:120,1')->name('webhooks.tamara');
Route::post('/webhooks/tuwaiqpay/{token}', TuwaiqPayWebhookController::class)->where('token', '[A-Za-z0-9]{32,128}')->middleware('throttle:120,1')->name('webhooks.tuwaiqpay');

// Vue applicant app. Guests may browse (onboarding, finder); data endpoints enforce auth.
// Paths containing a dot are left to real 404s so missing assets are never masked.
Route::get('/app/{path?}', AppShellController::class)
    ->where('path', '[^.]*')
    ->name('dashboard');

// Account settings (sign-in details, password, deletion) stay server-rendered.
Route::middleware('auth')->group(function () {
    // The member's orders, downloads and saved products.
    Route::get('/account/orders', [OrderController::class, 'index'])->name('orders.index');
    Route::get('/account/downloads', [DownloadController::class, 'index'])->name('downloads.index');
    Route::get('/account/wishlist', [WishlistController::class, 'index'])->name('wishlist.index');
    Route::prefix('account/addresses')->name('addresses.')->controller(AddressController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->middleware('throttle:30,1')->name('store');
        Route::put('/{address}', 'update')->whereNumber('address')->name('update');
        Route::post('/{address}/default', 'makeDefault')->whereNumber('address')->name('default');
        Route::delete('/{address}', 'destroy')->whereNumber('address')->name('destroy');
    });
    Route::post('/wishlist/{product}', [WishlistController::class, 'toggle'])->whereNumber('product')->middleware('throttle:60,1')->name('wishlist.toggle');
    Route::get('/account', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/account', [ProfileController::class, 'update'])->name('profile.update');
    // A new email or phone: the password, then a code sent to the new address.
    Route::post('/account/contact/code', [ContactChangeController::class, 'send'])->middleware('throttle:6,1')->name('account.contact.send');
    Route::post('/account/contact/confirm', [ContactChangeController::class, 'confirm'])->middleware('throttle:10,1')->name('account.contact.confirm');
    Route::post('/account/contact/cancel', [ContactChangeController::class, 'cancel'])->name('account.contact.cancel');
    Route::delete('/account', [ProfileController::class, 'destroy'])->name('profile.destroy');
    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('/notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.read-all');
    Route::post('/notifications/{notification}/open', [NotificationController::class, 'open'])->whereUuid('notification')->name('notifications.open');
    Route::get('/account/notifications', [NotificationController::class, 'settings'])->name('notifications.settings');
    Route::put('/account/notifications', [NotificationController::class, 'preferences'])->name('notifications.preferences');
    Route::post('/account/telegram', [TelegramAccountController::class, 'link'])->middleware('throttle:10,1')->name('telegram.link');
    Route::get('/account/telegram/connect', [TelegramAccountController::class, 'link'])->middleware('throttle:10,1')->name('telegram.connect');
    Route::delete('/account/telegram', [TelegramAccountController::class, 'unlink'])->name('telegram.unlink');
    Route::post('/account/whatsapp', [WhatsAppAccountController::class, 'link'])->middleware('throttle:10,1')->name('whatsapp.link');
    Route::delete('/account/whatsapp', [WhatsAppAccountController::class, 'unlink'])->name('whatsapp.unlink');
    Route::get('/account/profile', [MemberProfileController::class, 'edit'])->name('member-profile.edit');
    Route::patch('/account/profile', [MemberProfileController::class, 'update'])->name('member-profile.update');
    Route::get('/account/export', DataExportController::class)->middleware('throttle:5,1')->name('account.export');

    // Account pages split out of settings: security (password, two-factor, linked sign-ins) and privacy (export, delete).
    Route::get('/account/security', [AccountPageController::class, 'security'])->name('account.security');
    Route::get('/account/privacy', [AccountPageController::class, 'privacy'])->name('account.privacy');
    Route::get('/account/social/{provider}/link', [SocialLoginController::class, 'startLink'])->whereIn('provider', ['google', 'apple'])->middleware(['password.confirm', 'throttle:10,1'])->name('social.link');
    Route::delete('/account/social/{provider}', [SocialLoginController::class, 'unlink'])->whereIn('provider', ['google', 'apple'])->name('social.unlink');

    Route::post('/partners/apply', [PartnerProgramController::class, 'apply'])->middleware('throttle:5,1')->name('partners.apply');
    Route::get('/partners/dashboard', [PartnerProgramController::class, 'dashboard'])->name('partners.dashboard');
    Route::put('/partners/bank', [PartnerProgramController::class, 'bank'])->middleware('throttle:10,1')->name('partners.bank');
    Route::post('/partners/payout-request', [PartnerProgramController::class, 'requestPayout'])->middleware('throttle:5,1')->name('partners.request-payout');
    Route::get('/partners/payouts/{payout}/receipt', [PartnerProgramController::class, 'receipt'])->name('partners.receipt');

    Route::prefix('account/two-factor')->name('two-factor.')->controller(TwoFactorSettingsController::class)->group(function () {
        Route::get('/setup', 'setup')->name('setup');
        Route::post('/setup', 'confirm')->middleware('throttle:admin-mfa')->name('confirm');
        Route::get('/recovery-codes', 'recoveryCodes')->name('recovery-codes');
        Route::post('/recovery-codes', 'regenerate')->middleware('password.confirm')->name('recovery-codes.regenerate');
        Route::delete('/', 'destroy')->middleware('throttle:admin-mfa')->name('destroy');
    });
});

Route::prefix('admin')
    ->name('admin.')
    ->middleware(['auth', 'verified', 'can:'.Permission::AdminAccess->value])
    ->group(function () {
        // Two-factor setup and challenge: reachable before the session has passed MFA.
        Route::prefix('security/two-factor')->name('mfa.')->controller(TwoFactorController::class)->group(function () {
            Route::get('/setup', 'setup')->name('setup');
            Route::post('/setup', 'confirm')->middleware('throttle:admin-mfa')->name('confirm');
            Route::get('/challenge', 'challenge')->name('challenge');
            Route::post('/challenge', 'verify')->middleware('throttle:admin-mfa')->name('verify');
        });

        Route::middleware('admin.mfa')->group(function () {
            Route::get('/', AdminDashboardController::class)->name('dashboard');

            Route::get('/audit', [AuditLogController::class, 'index'])
                ->middleware('can:'.Permission::AuditView->value)
                ->name('audit.index');

            Route::middleware('can:'.Permission::EmailsView->value)->group(function () {
                Route::get('/emails', [EmailLogController::class, 'index'])->name('emails.index');
                Route::get('/emails/{email}', [EmailLogController::class, 'show'])->name('emails.show');
            });

            Route::prefix('translations')->name('translations.')->group(function () {
                Route::middleware('can:'.Permission::TranslationsEdit->value)->group(function () {
                    Route::get('/', [TranslationController::class, 'index'])->name('index');
                    Route::post('/preview/stop', [TranslationController::class, 'stopPreview'])->name('preview.stop');
                    Route::get('/{locale}', [TranslationController::class, 'edit'])->name('edit');
                    Route::post('/{locale}/drafts', [TranslationController::class, 'saveDrafts'])->name('drafts');
                    Route::get('/{locale}/export', [TranslationController::class, 'export'])->name('export');
                    Route::post('/{locale}/import', [TranslationController::class, 'import'])->name('import');
                    Route::post('/{locale}/preview', [TranslationController::class, 'preview'])->name('preview');
                });

                Route::middleware('can:'.Permission::TranslationsPublish->value)->group(function () {
                    Route::post('/{locale}/publish', [TranslationController::class, 'publish'])->name('publish');
                    Route::post('/{locale}/versions/{version}/restore', [TranslationController::class, 'restore'])
                        ->whereNumber('version')
                        ->name('restore');
                });
            });

            Route::middleware('can:'.Permission::LocalesManage->value)->group(function () {
                Route::post('/locales', [LocaleManagementController::class, 'store'])->name('locales.store');
                Route::patch('/locales/{locale}', [LocaleManagementController::class, 'update'])->name('locales.update');
            });

            Route::get('/visits', [VisitsController::class, 'index'])->middleware('can:'.Permission::UsersLive->value)->name('visits.index');
            Route::get('/visits/{breakdown}', [VisitsController::class, 'breakdown'])->middleware('can:'.Permission::UsersLive->value)->name('visits.breakdown');
            // The live list's refresh; the page itself is Visits → Live.
            Route::get('/live', [LiveVisitorsController::class, 'index'])->middleware('can:'.Permission::UsersLive->value)->name('live.index');
            Route::get('/live-cards', [SettingsController::class, 'liveCards'])->middleware('can:'.Permission::SettingsManage->value)->name('live-cards');
            Route::middleware('can:'.Permission::AiCostsView->value)->group(function () {
                Route::get('/ai-costs', [AiCostController::class, 'index'])->name('ai-costs.index');
                Route::put('/ai-costs/prices', [AiCostController::class, 'prices'])->name('ai-costs.prices');
            });
            Route::middleware('can:'.Permission::UsersView->value)->group(function () {
                Route::get('/members', [MemberController::class, 'index'])->name('members.index');
                Route::get('/members/{member}', [MemberController::class, 'show'])->name('members.show');
                Route::get('/newsletter', [NewsletterAdminController::class, 'index'])->name('newsletter.index');
                Route::get('/newsletter/export', [NewsletterAdminController::class, 'export'])->name('newsletter.export');
                Route::get('/referrals', [ReferralStatsController::class, 'index'])->name('referrals.index');
                Route::get('/campaign-links', [CampaignLinkController::class, 'index'])->name('campaign-links.index');
                Route::post('/campaign-links', [CampaignLinkController::class, 'store'])->name('campaign-links.store');
                Route::put('/campaign-links/{campaignLink}', [CampaignLinkController::class, 'update'])->name('campaign-links.update');
                Route::delete('/campaign-links/{campaignLink}', [CampaignLinkController::class, 'destroy'])->name('campaign-links.destroy');
            });
            Route::middleware('can:'.Permission::BillingView->value)->group(function () {
                Route::get('/payments', [AdminPaymentController::class, 'index'])->name('payments.index');
                Route::get('/payments/{payment}', [AdminPaymentController::class, 'show'])->name('payments.show');
                Route::get('/payments/{payment}/transfer-receipt', [AdminPaymentController::class, 'transferReceipt'])->name('payments.transfer-receipt');
                Route::get('/partners', [AdminPartnerController::class, 'index'])->name('partners.index');
                Route::get('/partners/{partner}', [AdminPartnerController::class, 'show'])->name('partners.show');
                Route::get('/partner-payouts/{payout}/receipt', [AdminPartnerController::class, 'receipt'])->name('partners.receipt');
            });
            Route::middleware('can:'.Permission::BillingManage->value)->group(function () {
                Route::post('/payments/{payment}/check', [AdminPaymentController::class, 'check'])->middleware('throttle:20,1')->name('payments.check');
                Route::post('/payments/{payment}/approve', [AdminPaymentController::class, 'approve'])->name('payments.approve');
                Route::post('/payments/{payment}/reject', [AdminPaymentController::class, 'reject'])->name('payments.reject');
                Route::get('/payment-accounts', [PaymentAccountController::class, 'index'])->name('payment-accounts.index');
                Route::post('/payment-accounts', [PaymentAccountController::class, 'store'])->name('payment-accounts.store');
                Route::put('/payment-accounts/{paymentAccount}', [PaymentAccountController::class, 'update'])->name('payment-accounts.update');
                Route::delete('/payment-accounts/{paymentAccount}', [PaymentAccountController::class, 'destroy'])->name('payment-accounts.destroy');
                Route::put('/payment-accounts-settings', [PaymentAccountController::class, 'settings'])->name('payment-accounts.settings');
                Route::put('/payment-methods', [PaymentAccountController::class, 'methods'])->name('payment-accounts.methods');
                Route::post('/partners/{partner}/decide', [AdminPartnerController::class, 'decide'])->name('partners.decide');
                Route::post('/partners/{partner}/payout', [AdminPartnerController::class, 'payout'])->name('partners.payout');
                Route::post('/partners/{partner}/reveal-iban', [AdminPartnerController::class, 'revealIban'])->name('partners.reveal-iban');
            });
            Route::post('/members/{member}/message', [MemberController::class, 'message'])
                ->middleware(['can:'.Permission::UsersManage->value, 'throttle:20,1'])
                ->name('members.message');
            Route::post('/members/{member}/unlock', [MemberController::class, 'unlock'])
                ->middleware('can:'.Permission::UsersManage->value)
                ->name('members.unlock');
            // The store: orders, the catalog, stock, shipping, coupons, reviews, requests, sales and its settings.
            Route::prefix('store')->name('store.')->group(function () {
                Route::middleware('can:'.Permission::StoreView->value)->group(function () {
                    Route::get('/orders', [AdminOrderController::class, 'index'])->name('orders.index');
                    Route::get('/orders/export', [AdminOrderController::class, 'export'])->name('orders.export');
                    Route::get('/orders/{order}', [AdminOrderController::class, 'show'])->whereNumber('order')->name('orders.show');
                    Route::get('/orders/{order}/invoice', [AdminOrderController::class, 'invoice'])->whereNumber('order')->name('orders.invoice');
                    Route::get('/orders/{order}/packing-slip', [AdminOrderController::class, 'packingSlip'])->whereNumber('order')->name('orders.packing-slip');
                    Route::get('/sales', AdminSalesController::class)->name('sales');
                    Route::get('/requests', [AdminOrderRequestController::class, 'index'])->name('requests.index');
                    Route::get('/inventory', [AdminInventoryController::class, 'index'])->name('inventory.index');
                    Route::get('/products', [AdminProductController::class, 'index'])->name('products.index');
                    Route::get('/products/export', [AdminProductController::class, 'export'])->name('products.export');
                });
                Route::middleware('can:'.Permission::OrdersManage->value)->prefix('orders/{order}')->name('orders.')->group(function () {
                    Route::post('/paid', [AdminOrderController::class, 'markPaid'])->whereNumber('order')->name('paid');
                    Route::post('/cod-confirm', [AdminOrderController::class, 'confirmCod'])->whereNumber('order')->name('cod-confirm');
                    Route::post('/shipments', [AdminOrderController::class, 'ship'])->whereNumber('order')->name('ship');
                    Route::patch('/shipments/{shipment}', [AdminOrderController::class, 'updateShipment'])->whereNumber('order')->whereNumber('shipment')->name('shipments.update');
                    Route::post('/items/{item}/deliver', [AdminOrderController::class, 'deliver'])->whereNumber('order')->whereNumber('item')->name('deliver');
                    Route::post('/items/{item}/downloads', [AdminOrderController::class, 'resetDownloads'])->whereNumber('order')->whereNumber('item')->name('downloads.reset');
                    Route::post('/resend', [AdminOrderController::class, 'resend'])->whereNumber('order')->middleware('throttle:10,1')->name('resend');
                    Route::post('/complete', [AdminOrderController::class, 'complete'])->whereNumber('order')->name('complete');
                    Route::post('/cancel', [AdminOrderController::class, 'cancel'])->whereNumber('order')->name('cancel');
                    Route::post('/notes', [AdminOrderController::class, 'note'])->whereNumber('order')->name('notes');
                    Route::patch('/customer', [AdminOrderController::class, 'updateCustomer'])->whereNumber('order')->name('customer');
                });
                Route::middleware('can:'.Permission::OrdersManage->value)->group(function () {
                    Route::post('/requests/{orderRequest}', [AdminOrderRequestController::class, 'decide'])->whereNumber('orderRequest')->name('requests.decide');
                });
                Route::middleware('can:'.Permission::RefundsManage->value)->group(function () {
                    Route::post('/orders/{order}/refund', [AdminOrderController::class, 'refund'])->whereNumber('order')->name('orders.refund');
                });
                Route::middleware('can:'.Permission::ProductsManage->value)->group(function () {
                    Route::get('/products/create', [AdminProductController::class, 'create'])->name('products.create');
                    Route::get('/products/import', [AdminProductImportController::class, 'show'])->name('products.import');
                    Route::get('/products/import/template', [AdminProductImportController::class, 'template'])->name('products.import.template');
                    Route::post('/products/import', [AdminProductImportController::class, 'preview'])->middleware('throttle:20,1')->name('products.import.preview');
                    Route::post('/products/import/run', [AdminProductImportController::class, 'run'])->middleware('throttle:20,1')->name('products.import.run');
                    Route::post('/products', [AdminProductController::class, 'store'])->name('products.store');
                    Route::get('/products/{product}/edit', [AdminProductController::class, 'edit'])->whereNumber('product')->name('products.edit');
                    Route::put('/products/{product}', [AdminProductController::class, 'update'])->whereNumber('product')->name('products.update');
                    Route::delete('/products/{product}', [AdminProductController::class, 'destroy'])->whereNumber('product')->name('products.destroy');
                    Route::post('/products/{product}/duplicate', [AdminProductController::class, 'duplicate'])->whereNumber('product')->name('products.duplicate');
                    Route::prefix('products/{product}')->name('products.')->group(function () {
                        Route::post('/images', [AdminProductPartsController::class, 'uploadImages'])->whereNumber('product')->name('images.store');
                        Route::patch('/images', [AdminProductPartsController::class, 'sortImages'])->whereNumber('product')->name('images.sort');
                        Route::delete('/images/{image}', [AdminProductPartsController::class, 'deleteImage'])->whereNumber('product')->whereNumber('image')->name('images.destroy');
                        Route::put('/options', [AdminProductPartsController::class, 'saveOptions'])->whereNumber('product')->name('options');
                        Route::put('/variants', [AdminProductPartsController::class, 'saveVariants'])->whereNumber('product')->name('variants');
                        Route::post('/files', [AdminProductPartsController::class, 'uploadFile'])->whereNumber('product')->name('files.store');
                        Route::get('/files/{file}', [AdminProductPartsController::class, 'downloadFile'])->whereNumber('product')->whereNumber('file')->name('files.show');
                        Route::delete('/files/{file}', [AdminProductPartsController::class, 'deleteFile'])->whereNumber('product')->whereNumber('file')->name('files.destroy');
                        Route::post('/keys', [AdminProductPartsController::class, 'importKeys'])->whereNumber('product')->name('keys.store');
                        Route::delete('/keys/{key}', [AdminProductPartsController::class, 'deleteKey'])->whereNumber('product')->whereNumber('key')->name('keys.destroy');
                        Route::post('/stock', [AdminProductPartsController::class, 'adjustStock'])->whereNumber('product')->name('stock');
                    });
                    Route::resource('categories', AdminStoreCategoryController::class)->except(['show']);
                    Route::resource('brands', AdminStoreBrandController::class)->except(['show']);
                    Route::get('/reviews', [AdminProductReviewController::class, 'index'])->name('reviews.index');
                    Route::patch('/reviews/{review}', [AdminProductReviewController::class, 'update'])->whereNumber('review')->name('reviews.update');
                    Route::delete('/reviews/{review}', [AdminProductReviewController::class, 'destroy'])->whereNumber('review')->name('reviews.destroy');
                });
                Route::middleware('can:'.Permission::StoreSetup->value)->group(function () {
                    Route::get('/shipping', [AdminShippingController::class, 'index'])->name('shipping.index');
                    Route::post('/shipping/zones', [AdminShippingController::class, 'storeZone'])->name('shipping.zones.store');
                    Route::put('/shipping/zones/{zone}', [AdminShippingController::class, 'updateZone'])->whereNumber('zone')->name('shipping.zones.update');
                    Route::delete('/shipping/zones/{zone}', [AdminShippingController::class, 'destroyZone'])->whereNumber('zone')->name('shipping.zones.destroy');
                    Route::post('/shipping/zones/{zone}/methods', [AdminShippingController::class, 'storeMethod'])->whereNumber('zone')->name('shipping.methods.store');
                    Route::put('/shipping/methods/{method}', [AdminShippingController::class, 'updateMethod'])->whereNumber('method')->name('shipping.methods.update');
                    Route::delete('/shipping/methods/{method}', [AdminShippingController::class, 'destroyMethod'])->whereNumber('method')->name('shipping.methods.destroy');
                    Route::post('/shipping/carriers', [AdminShippingController::class, 'storeCarrier'])->name('shipping.carriers.store');
                    Route::put('/shipping/carriers/{carrier}', [AdminShippingController::class, 'updateCarrier'])->whereNumber('carrier')->name('shipping.carriers.update');
                    Route::delete('/shipping/carriers/{carrier}', [AdminShippingController::class, 'destroyCarrier'])->whereNumber('carrier')->name('shipping.carriers.destroy');
                    Route::resource('coupons', AdminCouponController::class)->except(['show']);
                    Route::get('/settings', [AdminStoreSettingsController::class, 'edit'])->name('settings');
                });
            });

            Route::middleware('can:'.Permission::RolesManage->value)->group(function () {
                Route::put('/members/{member}/roles', [MemberController::class, 'roles'])->name('members.roles');
                Route::get('/roles', [RoleController::class, 'index'])->name('roles.index');
                Route::post('/roles', [RoleController::class, 'store'])->name('roles.store');
                Route::put('/roles/{role}', [RoleController::class, 'update'])->name('roles.update');
                Route::delete('/roles/{role}', [RoleController::class, 'destroy'])->name('roles.destroy');
                Route::get('/staff-alerts', [StaffAlertController::class, 'index'])->name('staff-alerts.index');
                Route::put('/staff-alerts', [StaffAlertController::class, 'update'])->name('staff-alerts.update');
                Route::get('/staff-alerts/telegram', [StaffAlertController::class, 'linkTelegram'])->middleware('throttle:10,1')->name('staff-alerts.telegram');
            });

            Route::middleware('can:'.Permission::BrandingManage->value)->group(function () {
                Route::get('/branding', [BrandingController::class, 'edit'])->name('branding.edit');
                Route::put('/branding', [BrandingController::class, 'update'])->name('branding.update');
                Route::put('/branding/footer', [FooterController::class, 'update'])->name('branding.footer.update');
                Route::put('/branding/styling', [StylingController::class, 'update'])->name('branding.styling.update');
                Route::post('/branding/styling/reset', [StylingController::class, 'reset'])->name('branding.styling.reset');
                Route::get('/homepage', [AdminHomepageController::class, 'edit'])->name('homepage.edit');
                Route::put('/homepage/sections/{section}', [AdminHomepageController::class, 'update'])->whereIn('section', Homepage::SECTIONS)->name('homepage.sections.update');
                Route::put('/homepage/hero', [HeroController::class, 'update'])->name('homepage.hero.update');
                Route::post('/homepage/hero/reset', [HeroController::class, 'reset'])->name('homepage.hero.reset');
                Route::post('/homepage/hero/scenes/{scene}/reset', [HeroController::class, 'resetScene'])->whereNumber('scene')->name('homepage.hero.scene.reset');
                Route::get('/styling', [StylingController::class, 'edit'])->name('styling.edit');
                Route::put('/styling', [StylingController::class, 'update'])->name('styling.update');
                Route::post('/styling/reset', [StylingController::class, 'reset'])->name('styling.reset');
                Route::put('/styling/hero', [HeroController::class, 'update'])->name('styling.hero.update');
                Route::post('/styling/hero/reset', [HeroController::class, 'reset'])->name('styling.hero.reset');
                Route::post('/styling/hero/scenes/{scene}/reset', [HeroController::class, 'resetScene'])->whereNumber('scene')->name('styling.hero.scene.reset');
            });

            Route::middleware('can:'.Permission::AnnouncementsSend->value)->group(function () {
                Route::get('/announcements', [AnnouncementController::class, 'index'])->name('announcements.index');
                Route::get('/announcements/create', [AnnouncementController::class, 'create'])->name('announcements.create');
                Route::post('/announcements', [AnnouncementController::class, 'store'])->middleware('throttle:10,1')->name('announcements.store');
            });

            Route::middleware('can:'.Permission::TestimonialsManage->value)->group(function () {
                Route::get('/testimonials', [TestimonialController::class, 'index'])->name('testimonials.index');
                Route::get('/testimonials/create', [TestimonialController::class, 'create'])->name('testimonials.create');
                Route::post('/testimonials', [TestimonialController::class, 'store'])->name('testimonials.store');
                Route::get('/testimonials/{testimonial}/edit', [TestimonialController::class, 'edit'])->name('testimonials.edit');
                Route::put('/testimonials/{testimonial}', [TestimonialController::class, 'update'])->name('testimonials.update');
                Route::delete('/testimonials/{testimonial}', [TestimonialController::class, 'destroy'])->name('testimonials.destroy');
                Route::post('/testimonials/{testimonial}/approve', [TestimonialController::class, 'approve'])->name('testimonials.approve');
                Route::post('/testimonials/{testimonial}/reject', [TestimonialController::class, 'reject'])->name('testimonials.reject');
                Route::post('/testimonials/{testimonial}/visibility', [TestimonialController::class, 'visibility'])->name('testimonials.visibility');
            });

            Route::middleware('can:'.Permission::NoticesManage->value)->group(function () {
                Route::get('/site-notices', [SiteNoticeController::class, 'index'])->name('site-notices.index');
                Route::get('/site-notices/create', [SiteNoticeController::class, 'create'])->name('site-notices.create');
                Route::post('/site-notices', [SiteNoticeController::class, 'store'])->name('site-notices.store');
                Route::get('/site-notices/{siteNotice}/edit', [SiteNoticeController::class, 'edit'])->name('site-notices.edit');
                Route::put('/site-notices/{siteNotice}', [SiteNoticeController::class, 'update'])->name('site-notices.update');
                Route::delete('/site-notices/{siteNotice}', [SiteNoticeController::class, 'destroy'])->name('site-notices.destroy');
            });

            // Telegram bots, their channels and groups, and what the site posts there (ADR-015).
            Route::middleware('can:'.Permission::TelegramManage->value)->prefix('telegram')->name('telegram.')->group(function () {
                Route::get('/', [TelegramBotController::class, 'index'])->name('bots');
                Route::post('/bots', [TelegramBotController::class, 'store'])->name('bots.store');
                Route::put('/bots/{bot}', [TelegramBotController::class, 'update'])->name('bots.update');
                Route::post('/bots/{bot}/webhook', [TelegramBotController::class, 'webhook'])->name('bots.webhook');
                Route::delete('/bots/{bot}', [TelegramBotController::class, 'destroy'])->name('bots.destroy');
                Route::get('/chats', [TelegramChatController::class, 'index'])->name('chats');
                Route::put('/chats/{chat}', [TelegramChatController::class, 'update'])->name('chats.update');
                Route::post('/chats/{chat}/test', [TelegramChatController::class, 'test'])->middleware('throttle:10,1')->name('chats.test');
                Route::delete('/chats/{chat}', [TelegramChatController::class, 'destroy'])->name('chats.destroy');
                Route::get('/templates', [TelegramMessageController::class, 'templates'])->name('templates');
                Route::put('/templates', [TelegramMessageController::class, 'updateTemplates'])->name('templates.update');
                Route::get('/broadcasts', [TelegramMessageController::class, 'broadcasts'])->name('broadcasts');
                Route::post('/broadcasts', [TelegramMessageController::class, 'storeBroadcast'])->middleware('throttle:20,1')->name('broadcasts.store');
                Route::delete('/broadcasts/{broadcast}', [TelegramMessageController::class, 'destroyBroadcast'])->name('broadcasts.destroy');
                Route::get('/posts', [TelegramMessageController::class, 'posts'])->name('posts');
                Route::post('/posts', [TelegramMessageController::class, 'storePost'])->middleware('throttle:20,1')->name('posts.store');
                Route::post('/posts/bulk', [TelegramMessageController::class, 'bulkPosts'])->middleware('throttle:30,1')->name('posts.bulk');
                Route::put('/posts/{post}', [TelegramMessageController::class, 'updatePost'])->name('posts.update');
                Route::post('/posts/{post}', [TelegramMessageController::class, 'decide'])->name('posts.decide');
            });

            // Chats on every channel (ADR-016): the inbox and contacts, auto-replies, and the channel switches.
            Route::middleware('can:'.Permission::ChatsInbox->value)->prefix('chats')->name('chats.')->group(function () {
                Route::get('/', [ChatInboxController::class, 'index'])->name('inbox');
                Route::get('/contacts', [ChatContactController::class, 'index'])->name('contacts');
                Route::get('/contacts/{contact}', [ChatInboxController::class, 'show'])->name('show');
                Route::post('/contacts/{contact}/reply', [ChatInboxController::class, 'reply'])->middleware('throttle:30,1')->name('reply');
                Route::post('/contacts/{contact}/mute', [ChatInboxController::class, 'mute'])->name('mute');
                Route::post('/contacts/{contact}/team', [ChatInboxController::class, 'team'])->name('team');
                Route::post('/contacts/{contact}/pause', [ChatInboxController::class, 'pause'])->name('pause');
                Route::post('/messages/{message}/flag', [ChatInboxController::class, 'flag'])->name('flag');
                Route::get('/messages/{message}/media', [ChatInboxController::class, 'media'])->name('media');
            });
            Route::middleware('can:'.Permission::ChatsManage->value)->prefix('chats')->name('chats.')->group(function () {
                Route::get('/answers', [ChatAnswerController::class, 'index'])->name('answers');
                Route::post('/answers', [ChatAnswerController::class, 'store'])->name('answers.store');
                Route::put('/answers/{reply}', [ChatAnswerController::class, 'update'])->name('answers.update');
                Route::delete('/answers/{reply}', [ChatAnswerController::class, 'destroy'])->name('answers.destroy');
                Route::get('/channels', [ChatChannelController::class, 'edit'])->name('channels');
                Route::put('/channels', [ChatChannelController::class, 'update'])->name('channels.update');
            });

            // The chat assistants' knowledge base: questions to review, notes, sources, tests, settings (ADR-016).
            Route::middleware('can:'.Permission::KnowledgeManage->value)->prefix('knowledge')->name('knowledge.')->group(function () {
                Route::get('/', [KnowledgeController::class, 'questions'])->name('questions');
                Route::post('/questions/reanswer', [KnowledgeController::class, 'reanswer'])->middleware('throttle:3,10')->name('questions.reanswer');
                Route::get('/questions/{question}', [KnowledgeController::class, 'question'])->name('questions.show');
                Route::post('/questions/{question}/verify', [KnowledgeController::class, 'verify'])->name('questions.verify');
                Route::post('/questions/{question}/status', [KnowledgeController::class, 'status'])->name('questions.status');
                Route::delete('/questions/{question}', [KnowledgeController::class, 'destroyQuestion'])->name('questions.destroy');
                Route::get('/notes', [KnowledgeController::class, 'notes'])->name('notes');
                Route::post('/notes', [KnowledgeController::class, 'storeNote'])->name('notes.store');
                Route::put('/notes/{note}', [KnowledgeController::class, 'updateNote'])->name('notes.update');
                Route::delete('/notes/{note}', [KnowledgeController::class, 'destroyNote'])->name('notes.destroy');
                Route::get('/sources', [KnowledgeController::class, 'sources'])->name('sources');
                Route::post('/sources/reindex', [KnowledgeController::class, 'reindex'])->middleware('throttle:3,10')->name('sources.reindex');
                Route::get('/test', [KnowledgeController::class, 'test'])->middleware('throttle:20,1')->name('test');
                Route::get('/chat', [KnowledgeController::class, 'chat'])->name('chat');
                Route::post('/learn/{contact}', [KnowledgeLearnController::class, 'suggest'])->middleware('throttle:10,1')->name('learn.suggest');
                Route::get('/learn', [KnowledgeLearnController::class, 'review'])->name('learn');
                Route::post('/learn', [KnowledgeLearnController::class, 'keep'])->name('learn.keep');
                Route::delete('/learn', [KnowledgeLearnController::class, 'discard'])->name('learn.discard');
                Route::post('/chat', [KnowledgeController::class, 'say'])->middleware('throttle:20,1')->name('chat.say');
                Route::delete('/chat', [KnowledgeController::class, 'clearChat'])->name('chat.clear');
                Route::get('/settings', [KnowledgeController::class, 'settings'])->name('settings');
                Route::put('/settings', [KnowledgeController::class, 'updateSettings'])->name('settings.update');
            });

            Route::middleware('can:'.Permission::FaqsManage->value)->group(function () {
                Route::get('/faqs', [FaqController::class, 'index'])->name('faqs.index');
                Route::get('/faqs/create', [FaqController::class, 'create'])->name('faqs.create');
                Route::post('/faqs', [FaqController::class, 'store'])->name('faqs.store');
                Route::get('/faqs/{faq}/edit', [FaqController::class, 'edit'])->name('faqs.edit');
                Route::put('/faqs/{faq}', [FaqController::class, 'update'])->name('faqs.update');
                Route::delete('/faqs/{faq}', [FaqController::class, 'destroy'])->name('faqs.destroy');
            });

            Route::middleware('can:'.Permission::PagesManage->value)->group(function () {
                Route::get('/pages', [AdminPageController::class, 'index'])->name('pages.index');
                Route::get('/pages/create', [AdminPageController::class, 'create'])->name('pages.create');
                Route::patch('/pages/site/{key}/visibility', [AdminPageController::class, 'visibility'])->where('key', '[a-z-]+')->name('pages.visibility');
                Route::get('/pages/menu', [SiteMenuController::class, 'edit'])->name('pages.menu');
                Route::put('/pages/menu', [SiteMenuController::class, 'update'])->name('pages.menu.update');
                Route::delete('/pages/menu', [SiteMenuController::class, 'reset'])->name('pages.menu.reset');
                Route::post('/pages', [AdminPageController::class, 'store'])->name('pages.store');
                Route::get('/pages/{page}/edit', [AdminPageController::class, 'edit'])->name('pages.edit');
                Route::put('/pages/{page}', [AdminPageController::class, 'update'])->name('pages.update');
                Route::patch('/pages/{page}/publish', [AdminPageController::class, 'publish'])->name('pages.publish');
                Route::delete('/pages/{page}', [AdminPageController::class, 'destroy'])->name('pages.destroy');
            });

            Route::middleware('can:'.Permission::BlogManage->value)->group(function () {
                // Studio: ideas for social media posts, their texts, and sharing them.
                Route::get('/studio', [StudioController::class, 'index'])->name('studio.index');
                Route::get('/studio/templates', [StudioController::class, 'templates'])->name('studio.templates');
                Route::put('/studio/template-options', [StudioController::class, 'saveTemplateOptions'])->name('studio.templates.options');
                Route::post('/studio/bulk', [StudioController::class, 'bulk'])->middleware('throttle:30,1')->name('studio.bulk');
                Route::get('/studio/templates/{template}', [StudioController::class, 'template'])->name('studio.templates.edit');
                Route::put('/studio/templates/{template}', [StudioController::class, 'saveTemplate'])->name('studio.templates.update');
                Route::post('/studio/templates/{template}/reset', [StudioController::class, 'resetTemplate'])->name('studio.templates.reset');
                Route::post('/studio', [StudioController::class, 'store'])->name('studio.store');
                Route::post('/studio/find', [StudioController::class, 'find'])->middleware('throttle:10,1')->name('studio.find');
                Route::put('/studio/{socialPost}', [StudioController::class, 'update'])->name('studio.update');
                Route::post('/studio/{socialPost}/write', [StudioController::class, 'write'])->middleware('throttle:20,1')->name('studio.write');
                Route::get('/studio/{socialPost}/design', [StudioController::class, 'design'])->name('studio.design');
                Route::post('/studio/{socialPost}/schedule', [StudioController::class, 'schedule'])->name('studio.schedule');
                Route::post('/studio/{socialPost}/unschedule', [StudioController::class, 'unschedule'])->name('studio.unschedule');
                Route::post('/studio/{socialPost}/images', [StudioController::class, 'saveImage'])->middleware('throttle:30,1')->name('studio.images.store');
                Route::get('/studio/{socialPost}/images/{index}', [StudioController::class, 'image'])->whereNumber('index')->name('studio.images.show');
                // The cover studio is a tab of the blog; its old address still leads there.
                Route::permanentRedirect('/cover-studio', '/admin/blog/cover-studio');
                Route::get('/blog/cover-studio', [CoverStudioController::class, 'index'])->name('blog.cover-studio.index');
                Route::post('/blog/cover-studio', [CoverStudioController::class, 'store'])->middleware('throttle:20,1')->name('blog.cover-studio.store');
                Route::put('/blog/cover-studio/settings', [CoverStudioController::class, 'settings'])->name('blog.cover-studio.settings');
                // A cover drawn with a Studio template, for a post or to download.
                Route::get('/blog/cover-studio/templates', [CoverStudioController::class, 'design'])->name('blog.cover-studio.design');
                Route::post('/blog/cover-studio/templates/{post}', [CoverStudioController::class, 'saveDesign'])->whereNumber('post')->middleware('throttle:30,1')->name('blog.cover-studio.design.save');
                Route::get('/blog/cover-studio/{token}/{file}', [CoverStudioController::class, 'file'])->whereIn('file', ['photo', 'logo', 'cover'])->name('blog.cover-studio.file');
                Route::post('/blog/cover-studio/{token}/use', [CoverStudioController::class, 'useAsCover'])->name('blog.cover-studio.use');
                Route::delete('/blog/cover-studio/{token}', [CoverStudioController::class, 'destroy'])->name('blog.cover-studio.destroy');
                // Article ideas: topics for blog articles, written by AI and scheduled by staff.
                Route::get('/blog/ideas', [BlogIdeaController::class, 'index'])->name('blog.ideas.index');
                Route::post('/blog/ideas', [BlogIdeaController::class, 'store'])->name('blog.ideas.store');
                Route::post('/blog/ideas/find', [BlogIdeaController::class, 'find'])->middleware('throttle:10,1')->name('blog.ideas.find');
                Route::post('/blog/ideas/bulk', [BlogIdeaController::class, 'bulk'])->middleware('throttle:20,1')->name('blog.ideas.bulk');
                Route::put('/blog/ideas/{idea}', [BlogIdeaController::class, 'update'])->name('blog.ideas.update');
                Route::post('/blog/ideas/{idea}/write', [BlogIdeaController::class, 'write'])->middleware('throttle:20,1')->name('blog.ideas.write');
                Route::post('/blog/ideas/{idea}/schedule', [BlogIdeaController::class, 'schedule'])->name('blog.ideas.schedule');
                Route::post('/blog/ideas/{idea}/unschedule', [BlogIdeaController::class, 'unschedule'])->name('blog.ideas.unschedule');
                // Any blog post as a Studio idea for a social media post.
                Route::post('/studio/from-post/{post}', [StudioController::class, 'fromPost'])->name('studio.from-post');
                Route::get('/blog', [BlogPostController::class, 'index'])->name('blog.index');
                Route::post('/blog/bulk', [BlogPostController::class, 'bulk'])->name('blog.bulk');
                Route::post('/blog/preview', [BlogPostController::class, 'preview'])->name('blog.preview');
                Route::get('/blog/transfer', [BlogTransferController::class, 'show'])->name('blog.transfer');
                Route::post('/blog/transfer/export', [BlogTransferController::class, 'export'])->name('blog.transfer.export');
                Route::post('/blog/transfer/import', [BlogTransferController::class, 'import'])->middleware('throttle:10,1')->name('blog.transfer.import');
                Route::get('/blog/categories', [BlogCategoryController::class, 'index'])->name('blog.categories.index');
                Route::get('/blog/categories/create', [BlogCategoryController::class, 'create'])->name('blog.categories.create');
                Route::post('/blog/categories', [BlogCategoryController::class, 'store'])->name('blog.categories.store');
                Route::get('/blog/categories/{category}/edit', [BlogCategoryController::class, 'edit'])->name('blog.categories.edit');
                Route::put('/blog/categories/{category}', [BlogCategoryController::class, 'update'])->name('blog.categories.update');
                Route::delete('/blog/categories/{category}', [BlogCategoryController::class, 'destroy'])->name('blog.categories.destroy');
                Route::get('/blog/comments', [BlogCommentController::class, 'index'])->name('blog.comments.index');
                Route::post('/blog/comments/bulk', [BlogCommentController::class, 'bulk'])->name('blog.comments.bulk');
                Route::get('/blog/create', [BlogPostController::class, 'create'])->name('blog.create');
                Route::post('/blog', [BlogPostController::class, 'store'])->name('blog.store');
                Route::get('/blog/{post}/edit', [BlogPostController::class, 'edit'])->name('blog.edit');
                Route::put('/blog/{post}', [BlogPostController::class, 'update'])->name('blog.update');
                Route::delete('/blog/{post}', [BlogPostController::class, 'destroy'])->name('blog.destroy');
            });

            Route::middleware('can:'.Permission::PropertiesManage->value)->prefix('properties')->name('properties.')->controller(AdminPropertyController::class)->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('/create', 'create')->name('create');
                Route::post('/', 'store')->name('store');
                Route::get('/{property}/edit', 'edit')->name('edit');
                Route::put('/{property}', 'update')->name('update');
                Route::delete('/{property}', 'destroy')->name('destroy');
                Route::post('/{property}/images', 'uploadImages')->name('images.store');
                Route::patch('/{property}/images', 'sortImages')->name('images.sort');
                Route::delete('/{property}/images/{image}', 'deleteImage')->name('images.destroy');
            });
            // Property types, cities and districts (App\Support\RealEstateCatalog).
            Route::middleware('can:'.Permission::PropertiesManage->value)->group(function () {
                Route::get('/property-types', [AdminPropertyTypeController::class, 'index'])->name('property-types.index');
                Route::post('/property-types', [AdminPropertyTypeController::class, 'store'])->name('property-types.store');
                Route::put('/property-types/{type}', [AdminPropertyTypeController::class, 'update'])->name('property-types.update');
                Route::delete('/property-types/{type}', [AdminPropertyTypeController::class, 'destroy'])->name('property-types.destroy');
                Route::get('/cities', [AdminCityController::class, 'index'])->name('cities.index');
                Route::post('/cities', [AdminCityController::class, 'store'])->name('cities.store');
                Route::get('/cities/{city}/edit', [AdminCityController::class, 'edit'])->name('cities.edit');
                Route::put('/cities/{city}', [AdminCityController::class, 'update'])->name('cities.update');
                Route::delete('/cities/{city}', [AdminCityController::class, 'destroy'])->name('cities.destroy');
                Route::post('/cities/{city}/districts', [AdminCityController::class, 'storeDistrict'])->name('cities.districts.store');
                Route::put('/districts/{district}', [AdminCityController::class, 'updateDistrict'])->name('districts.update');
                Route::delete('/districts/{district}', [AdminCityController::class, 'destroyDistrict'])->name('districts.destroy');
            });
            Route::middleware('can:'.Permission::RequestsManage->value)->prefix('request-forms')->name('request-forms.')->controller(AdminRequestFormController::class)->group(function () {
                Route::get('/', 'index')->name('index');
                Route::post('/', 'store')->name('store');
                Route::get('/{form:key}/edit', 'edit')->name('edit');
                Route::put('/{form:key}', 'update')->name('update');
                Route::delete('/{form:key}', 'destroy')->name('destroy');
            });
            Route::middleware('can:'.Permission::RequestsManage->value)->prefix('requests')->name('requests.')->controller(AdminPropertyRequestController::class)->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('/images/{image}', 'image')->whereNumber('image')->name('image');
                Route::get('/{request}', 'show')->whereNumber('request')->name('show');
                Route::put('/{request}', 'update')->whereNumber('request')->name('update');
                Route::post('/{request}/action', 'action')->whereNumber('request')->name('action');
                Route::get('/{request}/receipt', 'receipt')->whereNumber('request')->name('receipt');
                Route::delete('/{request}', 'destroy')->whereNumber('request')->name('destroy');
                Route::post('/{request}/convert', 'convert')->whereNumber('request')->name('convert');
            });
            Route::get('/features', [FeatureController::class, 'index'])->middleware('can:'.Permission::FeaturesManage->value)->name('features.index');
            Route::put('/features/{feature}', [FeatureController::class, 'update'])->middleware('can:'.Permission::FeaturesManage->value)->name('features.update');

            Route::middleware('can:'.Permission::SupportAccess->value)->prefix('support')->name('support.')->group(function () {
                Route::get('/', [SupportInboxController::class, 'index'])->name('index');
                Route::post('/compose', [SupportInboxController::class, 'compose'])->middleware('throttle:30,1')->name('compose');
                Route::post('/saved-replies', [SupportInboxController::class, 'saveReply'])->name('saved-replies.store');
                Route::delete('/saved-replies/{reply}', [SupportInboxController::class, 'deleteReply'])->name('saved-replies.destroy');
                Route::get('/attachments/{attachment}', [SupportInboxController::class, 'attachment'])->name('attachments.show');
                Route::get('/messages/{message}/html', [SupportInboxController::class, 'html'])->name('messages.html');
                Route::post('/{conversation}/reply', [SupportInboxController::class, 'reply'])->middleware('throttle:30,1')->name('reply');
                Route::post('/{conversation}/note', [SupportInboxController::class, 'note'])->name('note');
                Route::post('/{conversation}/status', [SupportInboxController::class, 'status'])->name('status');
                Route::post('/{conversation}/assign', [SupportInboxController::class, 'assign'])->name('assign');
                Route::post('/{conversation}/spam', [SupportInboxController::class, 'spam'])->name('spam');
                Route::post('/{conversation}/merge', [SupportInboxController::class, 'merge'])->name('merge');
                Route::post('/{conversation}/link', [SupportInboxController::class, 'link'])->name('link');
            });

            Route::middleware('can:'.Permission::SettingsManage->value)->group(function () {
                Route::get('/settings', [SettingsController::class, 'edit'])->name('settings.edit');
                Route::put('/settings', [SettingsController::class, 'update'])->name('settings.update');
            });

            Route::middleware('can:'.Permission::HealthView->value)->group(function () {
                Route::get('/health', HealthController::class)->name('health.index');
                Route::post('/health/clear-cache', [HealthController::class, 'clearCache'])->middleware('throttle:5,1')->name('health.clear-cache');
            });

            Route::middleware('can:'.Permission::EmailTemplatesManage->value)->group(function () {
                Route::get('/email-templates', [EmailTemplateController::class, 'index'])->name('email-templates.index');
                Route::get('/email-templates/{template}', [EmailTemplateController::class, 'edit'])->name('email-templates.edit');
                Route::put('/email-templates/{template}', [EmailTemplateController::class, 'update'])->name('email-templates.update');
                Route::post('/email-templates/{template}/reset', [EmailTemplateController::class, 'reset'])->name('email-templates.reset');
                Route::get('/email-templates/{template}/preview', [EmailTemplateController::class, 'preview'])->name('email-templates.preview');
                Route::post('/email-templates/{template}/test', [EmailTemplateController::class, 'test'])->middleware('throttle:10,1')->name('email-templates.test');
            });

            Route::middleware('can:'.Permission::IntegrationsManage->value)->group(function () {
                Route::get('/integrations', [IntegrationsController::class, 'index'])->name('integrations.index');
                Route::post('/integrations/mail-test', [IntegrationsController::class, 'sendTestMail'])
                    ->middleware('throttle:3,1')
                    ->name('integrations.mail-test');
                Route::put('/integrations/ai-model', [IntegrationsController::class, 'saveAiModel'])->name('integrations.ai-model');
                Route::post('/integrations/ai-test', [IntegrationsController::class, 'testAi'])->middleware('throttle:5,1')->name('integrations.ai-test');
                Route::put('/integrations/payments', [IntegrationsController::class, 'savePayments'])->name('integrations.payments');
                Route::put('/integrations/paymob', [IntegrationsController::class, 'savePaymob'])->name('integrations.paymob');
                Route::post('/integrations/paymob-test', [IntegrationsController::class, 'testPaymob'])->middleware('throttle:5,1')->name('integrations.paymob-test');
                Route::put('/integrations/instalments/{provider}', [IntegrationsController::class, 'saveInstalments'])->whereIn('provider', ['tabby', 'tamara'])->name('integrations.instalments');
                Route::post('/integrations/instalments/{provider}/webhook', [IntegrationsController::class, 'registerInstalmentsWebhook'])->whereIn('provider', ['tabby', 'tamara'])->middleware('throttle:5,1')->name('integrations.instalments-webhook');
                Route::post('/integrations/payments-test', [IntegrationsController::class, 'testPayments'])->middleware('throttle:5,1')->name('integrations.payments-test');
                Route::post('/integrations/payments-webhook', [IntegrationsController::class, 'generateWebhook'])->middleware('password.confirm')->name('integrations.payments-webhook');
                Route::post('/integrations/storage-test', [IntegrationsController::class, 'testStorage'])
                    ->middleware('throttle:5,1')
                    ->name('integrations.storage-test');
                Route::put('/integrations/storage-places', [IntegrationsController::class, 'savePlaces'])
                    ->middleware('throttle:5,1')
                    ->name('integrations.storage-places');
                Route::middleware('password.confirm')->whereIn('secret', array_keys(SecretStore::SECRETS))->group(function () {
                    Route::put('/integrations/secrets/{secret}', [IntegrationsController::class, 'saveSecret'])->name('integrations.secrets.save');
                    Route::delete('/integrations/secrets/{secret}', [IntegrationsController::class, 'removeSecret'])->name('integrations.secrets.remove');
                });
            });

            Route::get('/security/two-factor/recovery-codes', [TwoFactorController::class, 'recoveryCodes'])->name('mfa.recovery-codes');
            Route::post('/security/two-factor/recovery-codes', [TwoFactorController::class, 'regenerateRecoveryCodes'])->name('mfa.recovery-codes.regenerate');
        });
    });

require __DIR__.'/auth.php';

// Any other address (not the API): the site's own 404 page, in the visitor's language (session and locale run first).
Route::any('{fallbackPlaceholder}', fn () => abort(404))->where('fallbackPlaceholder', '^(?!api(/|$)).*')->fallback();
