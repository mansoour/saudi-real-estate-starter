<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Auth\LoginCodes;
use App\Services\Auth\TawkedException;
use App\Settings\SettingsService;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Signing in or up with a code (the sign-in overlay), in three steps answered as JSON:
 * 1. an email or phone receives a code; 2. the code signs an existing account in (through two-step
 * sign-in when it is on), or 3. someone new gives their first and last name and the other address
 * (a phone after an email, an email after a phone), and their account is created.
 * Whether an address has an account is never said before its code is entered.
 */
class CodeLoginController extends Controller
{
    private const PENDING = 'code_login.pending';

    private const VERIFIED = 'code_login.verified';

    public function __construct(private readonly LoginCodes $codes) {}

    public function send(Request $request): JsonResponse
    {
        $data = $request->validate([
            'channel' => ['required', Rule::in(LoginCodes::CHANNELS)],
            'destination' => ['required', 'string', 'max:255'],
        ]);
        $destination = LoginCodes::normalize($data['channel'], $data['destination']);
        if ($destination === null || ($data['channel'] === 'phone' && ! $this->codes->phoneAvailable())) {
            throw ValidationException::withMessages(['destination' => __('auth.code_login.invalid_'.$data['channel'])]);
        }

        try {
            $wait = $this->codes->send($data['channel'], $destination, $request->ip());
        } catch (TawkedException $exception) {
            throw ValidationException::withMessages(['destination' => __($exception->reason === 'invalid_destination' ? 'auth.code_login.phone_unsupported' : 'auth.code_login.unavailable')]);
        }
        if ($wait !== null) {
            throw ValidationException::withMessages(['destination' => __('auth.code_login.wait', ['seconds' => $wait])]);
        }
        $request->session()->put(self::PENDING, ['channel' => $data['channel'], 'destination' => $destination, 'at' => time()]);

        return response()->json(['data' => ['sent_to' => $destination, 'resend_in' => 60]]);
    }

    public function verify(Request $request): JsonResponse
    {
        $request->validate(['code' => ['required', 'string', 'max:12']]);
        $pending = $request->session()->get(self::PENDING);
        if (! $pending || time() - $pending['at'] > 60 * (int) config('saas.login_codes.minutes')) {
            throw ValidationException::withMessages(['code' => __('auth.code_login.expired')]);
        }
        if (! $this->codes->verify($pending['channel'], $pending['destination'], (string) $request->input('code'))) {
            throw ValidationException::withMessages(['code' => __('auth.code_login.wrong')]);
        }
        $request->session()->forget(self::PENDING);

        $user = $this->codes->account($pending['channel'], $pending['destination']);
        if ($user !== null) {
            // The code proves the address: an email account counts as confirmed from now on.
            if ($pending['channel'] === 'email' && ! $user->hasVerifiedEmail()) {
                $user->forceFill(['email_verified_at' => now()])->save();
            }

            return $this->signIn($request, $user);
        }

        if (! app(SettingsService::class)->get('security.registration_open')) {
            throw ValidationException::withMessages(['code' => __('auth.register.closed')]);
        }
        $request->session()->put(self::VERIFIED, ['channel' => $pending['channel'], 'destination' => $pending['destination'], 'at' => time()]);

        return response()->json(['data' => ['step' => 'details', 'ask' => $pending['channel'] === 'email' ? 'phone' : 'email']]);
    }

    public function details(Request $request): JsonResponse
    {
        $verified = $request->session()->get(self::VERIFIED);
        if (! $verified || time() - $verified['at'] > 1800) {
            throw ValidationException::withMessages(['first_name' => __('auth.code_login.expired')]);
        }
        $byEmail = $verified['channel'] === 'email';
        if (! $byEmail) {
            $request->merge(['email' => mb_strtolower(trim((string) $request->input('email')))]);
        } else {
            $request->merge(['phone' => LoginCodes::normalize('phone', (string) $request->input('phone')) ?? $request->input('phone')]);
        }
        $data = $request->validate([
            'first_name' => ['required', 'string', 'max:60'],
            'last_name' => ['required', 'string', 'max:60'],
            'email' => $byEmail ? ['nullable'] : ['required', 'email', 'max:255', Rule::unique(User::class, 'email')],
            'phone' => $byEmail ? ['required', 'string', 'regex:/^\+[1-9]\d{7,14}$/'] : ['nullable'],
            'marketing' => ['nullable', 'boolean'],
        ], ['phone.regex' => __('auth.code_login.invalid_phone')]);

        // The address may have been registered meanwhile: then that account signs in.
        $existing = $this->codes->account($verified['channel'], $verified['destination']);
        if ($existing !== null) {
            $request->session()->forget(self::VERIFIED);

            return $this->signIn($request, $existing);
        }

        $user = new User;
        $user->forceFill([
            'name' => trim($data['first_name'].' '.$data['last_name']),
            'email' => $byEmail ? $verified['destination'] : $data['email'],
            'phone' => $byEmail ? $data['phone'] : $verified['destination'],
            // Only a phone proven by its code signs in; one given after an email is kept as contact.
            'login_phone' => $byEmail ? null : $verified['destination'],
            'password' => Hash::make(Str::random(48)),
            'locale' => app()->getLocale(),
            'signup_method' => $verified['channel'],
            'terms_accepted_at' => now(),
            'marketing_opt_in' => $request->boolean('marketing'),
            'marketing_opt_in_at' => $request->boolean('marketing') ? now() : null,
            // The email the code went to is proven; one given after a phone is confirmed by email.
            'email_verified_at' => $byEmail || ! app(SettingsService::class)->get('security.email_verification') ? now() : null,
        ])->save();
        $request->session()->forget(self::VERIFIED);

        event(new Registered($user));

        return $this->signIn($request, $user, created: true);
    }

    private function signIn(Request $request, User $user, bool $created = false): JsonResponse
    {
        if ($user->hasTwoFactorEnabled()) {
            $request->merge(['remember' => true]);
            TwoFactorLoginController::begin($request, $user);

            return response()->json(['data' => ['redirect' => route('two-factor.login')]]);
        }

        Auth::login($user, true);
        $request->session()->regenerate();

        return response()->json(['data' => ['redirect' => $request->session()->pull('url.intended', route('dashboard')), 'created' => $created]]);
    }
}
