<?php

use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\CodeLoginController;
use App\Http\Controllers\Auth\ConfirmablePasswordController;
use App\Http\Controllers\Auth\EmailVerificationNotificationController;
use App\Http\Controllers\Auth\EmailVerificationPromptController;
use App\Http\Controllers\Auth\NewPasswordController;
use App\Http\Controllers\Auth\PasswordController;
use App\Http\Controllers\Auth\PasswordResetLinkController;
use App\Http\Controllers\Auth\RegisteredUserController;
use App\Http\Controllers\Auth\SocialLoginController;
use App\Http\Controllers\Auth\TwoFactorLoginController;
use App\Http\Controllers\Auth\VerifyEmailController;
use Illuminate\Support\Facades\Route;

// The provider's answer: signs in (signed out) or links the provider (signed in, from Security).
Route::match(['get', 'post'], 'auth/{provider}/callback', [SocialLoginController::class, 'callback'])
    ->whereIn('provider', ['google', 'apple'])->middleware('throttle:20,1')->name('social.callback');

Route::middleware('guest')->group(function () {
    Route::get('register', [RegisteredUserController::class, 'create'])
        ->name('register');

    // Signing in or up with a code sent to an email or phone (the sign-in window).
    Route::post('login/code', [CodeLoginController::class, 'send'])->middleware('throttle:20,1')->name('login.code.send');
    Route::post('login/code/verify', [CodeLoginController::class, 'verify'])->middleware('throttle:30,1')->name('login.code.verify');
    Route::post('login/code/details', [CodeLoginController::class, 'details'])->middleware('throttle:20,1')->name('login.code.details');

    // Limits per address against automated sign-ups and reset emails (each still has its own checks).
    Route::post('register', [RegisteredUserController::class, 'store'])->middleware('throttle:10,1');

    Route::get('login', [AuthenticatedSessionController::class, 'create'])
        ->name('login');

    // Sign in with Google or Apple (Apple returns with a POST).
    Route::get('auth/{provider}/redirect', [SocialLoginController::class, 'redirect'])
        ->whereIn('provider', ['google', 'apple'])->middleware('throttle:20,1')->name('social.redirect');
    Route::get('auth/social/confirm', [SocialLoginController::class, 'confirm'])->name('social.confirm');
    Route::post('auth/social/confirm', [SocialLoginController::class, 'complete'])->middleware('throttle:10,1');

    Route::post('login', [AuthenticatedSessionController::class, 'store']);

    Route::get('two-factor-challenge', [TwoFactorLoginController::class, 'create'])
        ->name('two-factor.login');

    Route::post('two-factor-challenge', [TwoFactorLoginController::class, 'store'])
        ->middleware('throttle:admin-mfa')
        ->name('two-factor.login.store');

    Route::get('forgot-password', [PasswordResetLinkController::class, 'create'])
        ->name('password.request');

    Route::post('forgot-password', [PasswordResetLinkController::class, 'store'])
        ->middleware('throttle:6,1')->name('password.email');

    Route::get('reset-password/{token}', [NewPasswordController::class, 'create'])
        ->name('password.reset');

    Route::post('reset-password', [NewPasswordController::class, 'store'])
        ->middleware('throttle:6,1')->name('password.store');
});

Route::middleware('auth')->group(function () {
    Route::get('verify-email', EmailVerificationPromptController::class)
        ->name('verification.notice');

    Route::get('verify-email/{id}/{hash}', VerifyEmailController::class)
        ->middleware(['signed', 'throttle:6,1'])
        ->name('verification.verify');

    Route::post('email/verification-notification', [EmailVerificationNotificationController::class, 'store'])
        ->middleware('throttle:6,1')
        ->name('verification.send');

    Route::get('confirm-password', [ConfirmablePasswordController::class, 'show'])
        ->name('password.confirm');

    Route::post('confirm-password', [ConfirmablePasswordController::class, 'store'])->middleware('throttle:6,1');

    Route::put('password', [PasswordController::class, 'update'])->middleware('throttle:6,1')->name('password.update');
    // A first password: a code to the member's email or phone proves it is them.
    Route::post('password/code', [PasswordController::class, 'sendCode'])->middleware('throttle:6,1')->name('password.code');

    Route::post('logout', [AuthenticatedSessionController::class, 'destroy'])
        ->name('logout');
});
