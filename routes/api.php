<?php

use App\Http\Controllers\Api\V1\AiController;
use App\Http\Controllers\Api\V1\AskController;
use App\Http\Controllers\Api\V1\CatalogController;
use App\Http\Controllers\Api\V1\DashboardController;
use App\Http\Controllers\Api\V1\DeviceController;
use App\Http\Controllers\Api\V1\ExtensionController;
use App\Http\Controllers\Api\V1\ExtensionPairingController;
use App\Http\Controllers\Api\V1\LocaleController;
use App\Http\Controllers\Api\V1\MeController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\OnboardingController;
use App\Http\Controllers\Api\V1\StoreController;
use App\Http\Controllers\Api\V1\TaskController;
use App\Http\Controllers\Api\V1\VerificationEmailController;
use App\Http\Controllers\DataExportController;
use App\Onboarding\OnboardingSteps;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->name('api.v1.')->group(function () {
    Route::get('/catalogs/{locale}', [CatalogController::class, 'show'])->name('catalogs.show');
    Route::put('/locale', [LocaleController::class, 'update'])->name('locale.update');

    // Visitors can see a suggested plan before creating an account; nothing is stored.
    Route::post('/onboarding/preview', [OnboardingController::class, 'preview'])->middleware('throttle:60,1')->name('onboarding.preview');

    // Chrome extension pairing (ADR-011). Starting and polling need no account;
    // the extension proves itself with the secret it received when starting.
    Route::post('/extension/pairings', [ExtensionPairingController::class, 'store'])
        ->middleware(['feature:extension', 'extension.version', 'throttle:extension-pairing'])
        ->name('extension.pairings.store');
    Route::post('/extension/pairings/{pairing}/token', [ExtensionPairingController::class, 'token'])
        ->whereUuid('pairing')
        ->middleware('throttle:extension-poll')
        ->name('extension.pairings.token');

    // A paired extension: its scoped token works here and nowhere else.
    Route::middleware(['auth:sanctum', 'token.extension', 'feature:extension', 'extension.version'])->prefix('extension')->name('extension.')->group(function () {
        Route::get('/session', [ExtensionController::class, 'session'])->name('session');
        Route::delete('/session', [ExtensionController::class, 'destroy'])->name('session.destroy');
        Route::get('/home', [ExtensionController::class, 'home'])->middleware('verified.api')->name('home');
        Route::get('/notifications', [ExtensionController::class, 'notifications'])->middleware('throttle:30,1')->name('notifications');
        Route::post('/notifications/read-all', [ExtensionController::class, 'readNotifications'])->name('notifications.read-all');
        Route::get('/usage', [ExtensionController::class, 'usage'])->middleware('throttle:30,1')->name('usage');
    });

    // The store's catalog, for anyone (docs/store.md); ordering happens on the website's checkout.
    Route::prefix('store')->name('store.')->controller(StoreController::class)->middleware('throttle:120,1')->group(function () {
        Route::get('/products', 'products')->name('products.index');
        Route::get('/products/{slug}', 'product')->where('slug', '[a-z0-9-]+')->name('products.show');
        Route::get('/categories', 'categories')->name('categories.index');
    });

    Route::middleware(['auth:sanctum', 'token.app'])->group(function () {
        Route::get('/me', MeController::class)->name('me');
        Route::post('/me/verification-email', VerificationEmailController::class)->middleware('throttle:6,1')->name('me.verification-email');

        Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
        Route::post('/notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.read-all');
        Route::post('/notifications/{notification}/read', [NotificationController::class, 'read'])->whereUuid('notification')->name('notifications.read');

        // Onboarding answers are preferences only, so available right after sign-up, before email verification.
        Route::get('/onboarding', [OnboardingController::class, 'show'])->name('onboarding.show');
        Route::put('/onboarding/steps/{step}', [OnboardingController::class, 'saveStep'])
            ->whereIn('step', OnboardingSteps::ORDER)
            ->name('onboarding.steps.save');
        Route::post('/onboarding/import', [OnboardingController::class, 'import'])->name('onboarding.import');
        Route::post('/onboarding/complete', [OnboardingController::class, 'complete'])->name('onboarding.complete');
        Route::post('/onboarding/reset', [OnboardingController::class, 'reset'])->name('onboarding.reset');

        Route::get('/dashboard', DashboardController::class)->name('dashboard');

        Route::middleware('verified.api')->group(function () {
            // The member's own orders.
            Route::get('/store/orders', [StoreController::class, 'orders'])->name('store.orders.index');
            Route::get('/store/orders/{number}', [StoreController::class, 'order'])->whereNumber('number')->name('store.orders.show');

            // The example feature (docs/adding-a-feature.md): a plan limits how many open tasks a member keeps.
            Route::middleware('feature:tasks')->controller(TaskController::class)->prefix('/tasks')->name('tasks.')->group(function () {
                Route::get('/', 'index')->name('index');
                Route::post('/', 'store')->middleware('throttle:60,1')->name('store');
                Route::patch('/{task}', 'update')->name('update');
                Route::delete('/{task}', 'destroy')->name('destroy');
            });

            Route::post('/extension/pairings/approve', [ExtensionPairingController::class, 'approve'])
                ->middleware(['feature:extension', 'throttle:10,1'])
                ->name('extension.pairings.approve');
            Route::get('/devices', [DeviceController::class, 'index'])->name('devices.index');
            Route::delete('/devices/{device}', [DeviceController::class, 'destroy'])->whereNumber('device')->name('devices.destroy');

            Route::get('/export', DataExportController::class)->middleware('throttle:5,1')->name('export');

            // AI help: each a plan feature with a monthly allowance (counted in AiController).
            Route::prefix('/ai')->name('ai.')->middleware('throttle:20,1')->controller(AiController::class)->group(function () {
                Route::post('/help', 'help')->middleware('feature:ai_basic')->name('help');
                Route::post('/write', 'write')->middleware('feature:ai_writing')->name('write');
                Route::post('/review', 'review')->middleware('feature:ai_review')->name('review');
                // The assistant (ADR-016): general questions free, personal ones on the plan's daily allowance.
                Route::post('/ask', [AskController::class, 'store'])->name('ask');
                Route::post('/ask/{question}/feedback', [AskController::class, 'feedback'])->whereNumber('question')->name('ask.feedback');
            });
        });
    });
});
