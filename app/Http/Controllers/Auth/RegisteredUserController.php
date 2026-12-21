<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Security\Recaptcha;
use App\Services\Auth\LoginCodes;
use App\Settings\SettingsService;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class RegisteredUserController extends Controller
{
    /**
     * Display the registration view.
     */
    public function create(): View|RedirectResponse
    {
        if (! $this->open()) {
            return redirect()->route('login')->with('status', __('auth.register.closed'));
        }

        return view('auth.register');
    }

    /**
     * Handle an incoming registration request.
     *
     * @throws ValidationException
     */
    public function store(Request $request): RedirectResponse|JsonResponse
    {
        if (! $this->open()) {
            return $request->expectsJson()
                ? response()->json(['error' => ['code' => 'registration_closed', 'message' => __('auth.register.closed')]], 403)
                : redirect()->route('login')->with('status', __('auth.register.closed'));
        }

        // The mobile in the one form accounts keep it (+9665…): the country code chosen, the number typed.
        $request->merge(['phone' => self::mobile((string) $request->input('phone_dial', '+966'), (string) $request->input('phone'))]);
        $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:'.User::class],
            'phone_dial' => ['nullable', Rule::in(LoginCodes::DIALS)],
            'phone' => ['required', 'string', 'regex:/^\+[1-9]\d{7,14}$/'],
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
            'terms' => ['accepted'],
            'marketing' => ['nullable', 'boolean'],
            // "How did you hear about us?", when staff ask it (optional to answer).
            'referral_source' => ['nullable', Rule::in($this->referralOptions())],
            // Required while reCAPTCHA is on, so leaving the field out does not skip the check.
            'recaptcha_token' => [Rule::requiredIf(fn () => app(Recaptcha::class)->enabledFor('register')), function (string $attribute, mixed $value, \Closure $fail) use ($request) {
                if (! app(Recaptcha::class)->passes('register', is_string($value) ? $value : null, $request->ip())) {
                    $fail(__('ui.recaptcha.failed'));
                }
            }],
        ], ['recaptcha_token.required' => __('ui.recaptcha.failed'), 'terms.accepted' => __('auth.register.terms_required'), 'phone.regex' => __('auth.code_login.invalid_phone')]);

        $user = User::create([
            'name' => $request->name,
            'email' => $request->email,
            // A contact number; signing in by phone needs it proven by a code.
            'phone' => $request->phone,
            'password' => Hash::make($request->password),
            'password_set_at' => now(),
            // The language they signed up in: every email after this one comes in it too.
            'locale' => app()->getLocale(),
        ]);
        // Consents: the terms (required above) and, only when ticked, news and offers.
        $user->forceFill([
            'terms_accepted_at' => now(),
            'marketing_opt_in' => $request->boolean('marketing'),
            'referral_source' => $request->input('referral_source') ?: null,
            'marketing_opt_in_at' => $request->boolean('marketing') ? now() : null,
        ])->save();

        // With email confirmation switched off (Settings → Security) the address counts as
        // confirmed straight away, so no confirmation email is sent.
        if (! app(SettingsService::class)->get('security.email_verification')) {
            $user->forceFill(['email_verified_at' => now()])->save();
        }

        event(new Registered($user));

        Auth::login($user);

        // A sign-up made from a script (JSON) stays on its page.
        if ($request->expectsJson()) {
            return response()->json(['data' => ['signed_in' => true, 'email_verification' => $user->email_verified_at === null]], 201);
        }

        // Back to where they were going (a plan's checkout), else the app.
        return redirect()->intended(route('dashboard', absolute: false));
    }

    /**
     * New sign-ups can be paused in Settings → Security; existing accounts still sign in.
     */
    private function open(): bool
    {
        return (bool) app(SettingsService::class)->get('security.registration_open');
    }

    /**
     * The answers offered to "How did you hear about us?" (none while the question is off).
     *
     * @return list<string>
     */
    private function referralOptions(): array
    {
        $settings = app(SettingsService::class);

        return $settings->get('security.referral_question') ? (array) $settings->get('security.referral_options') : [];
    }

    /** The number with its country code: typed with a + (or 00) as it is, else the chosen code before it. */
    private static function mobile(string $dial, string $number): string
    {
        $typed = preg_replace('/[^\d+]/', '', $number) ?? '';
        if ($typed === '') {
            return '';
        }
        $full = str_starts_with($typed, '+') || str_starts_with($typed, '00') ? $typed : $dial.ltrim($typed, '0');

        return LoginCodes::normalize('phone', $full) ?? $full;
    }
}
