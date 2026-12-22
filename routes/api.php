<?php

use App\Http\Controllers\Api\V1\CatalogController;
use App\Http\Controllers\Api\V1\DashboardController;
use App\Http\Controllers\Api\V1\LocaleController;
use App\Http\Controllers\Api\V1\MeController;
use App\Http\Controllers\Api\V1\MemberPropertyController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\VerificationEmailController;
use App\Http\Controllers\DataExportController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->name('api.v1.')->group(function () {
    Route::get('/catalogs/{locale}', [CatalogController::class, 'show'])->name('catalogs.show');
    Route::put('/locale', [LocaleController::class, 'update'])->name('locale.update');

    Route::middleware('auth:sanctum')->group(function () {
        Route::get('/me', MeController::class)->name('me');
        Route::post('/me/verification-email', VerificationEmailController::class)->middleware('throttle:6,1')->name('me.verification-email');

        Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
        Route::post('/notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.read-all');
        Route::post('/notifications/{notification}/read', [NotificationController::class, 'read'])->whereUuid('notification')->name('notifications.read');

        // The member's area (/app): an overview, their favourite properties, their requests and what they paid for them.
        Route::get('/dashboard', DashboardController::class)->name('dashboard');
        Route::get('/favorites', [MemberPropertyController::class, 'favorites'])->name('favorites.index');
        Route::delete('/favorites/{property}', [MemberPropertyController::class, 'forget'])->whereNumber('property')->name('favorites.destroy');
        Route::get('/requests', [MemberPropertyController::class, 'requests'])->name('requests.index');
        Route::get('/requests/{propertyRequest}', [MemberPropertyController::class, 'request'])->whereNumber('propertyRequest')->name('requests.show');
        Route::get('/payments', [MemberPropertyController::class, 'payments'])->name('payments.index');

        Route::middleware('verified.api')->group(function () {
            Route::get('/export', DataExportController::class)->middleware('throttle:5,1')->name('export');

        });
    });
});
