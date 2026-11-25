<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\SocialAccount;
use App\Models\User;
use App\Services\Auth\SocialProviders;
use App\Settings\SettingsService;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\RedirectResponse as SymfonyRedirect;
use Throwable;

/**
 * Sign in with Google or Apple. A linked account signs straight in; an account with the
 * same verified email is linked first; someone new confirms the terms on one short page
 * before their account is made. Two-factor sign-in still asks for its code.
 */
class SocialLoginController extends Controller
{
    private const PENDING = 'social.pending';

    public function __construct(private readonly SocialProviders $providers) {}

    public function redirect(Request $request, string $provider): SymfonyRedirect
    {
        abort_unless($this->providers->configured($provider), 404);

        // Started from inside the app (e.g. the end of the starting questions): return there.
        $return = (string) $request->query('return', '');
        if (preg_match('#^/app(/[A-Za-z0-9/_\-]*)?$#', $return)) {
            $request->session()->put('url.intended', url($return));
        }

        return $this->providers->driver($provider)->redirect();
    }

    /**
     * Links Google or Apple to the signed-in member (Account → Security): the provider's answer
     * comes back to the usual callback, which links instead of signing in.
     */
    public function startLink(Request $request, string $provider): SymfonyRedirect
    {
        abort_unless($this->providers->configured($provider), 404);

        return $this->providers->driver($provider)->redirect();
    }

    public function unlink(Request $request, string $provider): RedirectResponse
    {
        $user = $request->user();
        $others = SocialAccount::query()->where('user_id', $user->id)->where('provider', '!=', $provider)->exists();

        // Without a password of their own and another linked account, the member could not sign in again.
        if (! $user->hasOwnPassword() && ! $others) {
            return redirect()->route('account.security')->with('social-error', 'account.linked.needs_password');
        }

        SocialAccount::query()->where(['user_id' => $user->id, 'provider' => $provider])->delete();

        return redirect()->route('account.security')->with('status', 'social-unlinked');
    }

    public function callback(Request $request, string $provider): RedirectResponse
    {
        abort_unless($this->providers->configured($provider), 404);

        // Apple answers with a cross-site POST, which carries no session cookie: keep its answer
        // a moment and continue here as a same-site GET, which does (so a signed-in member links).
        if ($request->isMethod('post')) {
            $key = Str::random(40);
            Cache::put("social-resume:{$key}", $request->only(['code', 'state', 'id_token', 'user']), now()->addMinutes(5));

            return redirect()->route('social.callback', ['provider' => $provider, 'resume' => $key]);
        }
        if (is_string($resume = $request->query('resume'))) {
            $request->merge((array) Cache::pull("social-resume:{$resume}", []));
        }

        try {
            $social = $this->providers->driver($provider)->user();
        } catch (Throwable $exception) {
            Log::info('social.callback_failed', ['provider' => $provider, 'message' => $exception->getMessage()]);

            return $this->back('auth.social.failed');
        }

        $email = Str::lower((string) $social->getEmail());
        // Google says whether the address is verified; Apple only gives verified ones.
        $verified = $provider === 'apple' || (bool) ($social->getRaw()['email_verified'] ?? false);

        $linked = SocialAccount::query()->where(['provider' => $provider, 'provider_user_id' => (string) $social->getId()])->first();

        // Signed in: this links the provider to the member's own account.
        if ($request->user()) {
            if ($linked && $linked->user_id !== $request->user()->id) {
                return redirect()->route('account.security')->with('social-error', 'auth.social.taken');
            }
            $this->link($request->user(), $provider, (string) $social->getId(), $email);

            return redirect()->route('account.security')->with('status', 'social-linked');
        }

        if ($linked) {
            return $this->signIn($request, $linked->user);
        }

        if ($email === '' || ! $verified) {
            return $this->back('auth.social.no_email');
        }

        $existing = User::query()->where('email', $email)->first();
        if ($existing) {
            // An account whose owner never proved the address may belong to someone else who typed it.
            if (! $existing->hasVerifiedEmail()) {
                return $this->back('auth.social.unverified_account');
            }
            $this->link($existing, $provider, (string) $social->getId(), $email);

            return $this->signIn($request, $existing);
        }

        if (! app(SettingsService::class)->get('security.registration_open')) {
            return $this->back('auth.register.closed');
        }

        $request->session()->put(self::PENDING, [
            'provider' => $provider,
            'id' => (string) $social->getId(),
            'email' => $email,
            'name' => trim((string) $social->getName()) ?: Str::before($email, '@'),
        ]);

        return redirect()->route('social.confirm');
    }

    /**
     * Someone new: their name and email from the provider, and the terms to accept.
     */
    public function confirm(Request $request): View|RedirectResponse
    {
        $pending = $request->session()->get(self::PENDING);

        return $pending ? view('auth.social-confirm', ['pending' => $pending]) : redirect()->route('login');
    }

    public function complete(Request $request): RedirectResponse
    {
        $pending = $request->session()->get(self::PENDING);
        if (! $pending) {
            return redirect()->route('login');
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'terms' => ['accepted'],
            'marketing' => ['nullable', 'boolean'],
        ], ['terms.accepted' => __('auth.register.terms_required')]);

        // The address may have been registered meanwhile: then it is linked, not duplicated.
        $user = User::query()->where('email', $pending['email'])->first();
        if ($user && ! $user->hasVerifiedEmail()) {
            $request->session()->forget(self::PENDING);

            return $this->back('auth.social.unverified_account');
        }
        if (! $user) {
            $user = DB::transaction(function () use ($data, $pending, $request) {
                // The language they signed up in: every email after this one comes in it too.
                $user = User::create(['name' => $data['name'], 'email' => $pending['email'], 'password' => Hash::make(Str::random(48)), 'locale' => app()->getLocale()]);
                $user->forceFill([
                    'email_verified_at' => now(), // the provider has verified it
                    'signup_method' => $pending['provider'],
                    'terms_accepted_at' => now(),
                    'marketing_opt_in' => $request->boolean('marketing'),
                    'marketing_opt_in_at' => $request->boolean('marketing') ? now() : null,
                ])->save();

                return $user;
            });
            event(new Registered($user));
        }

        $this->link($user, $pending['provider'], $pending['id'], $pending['email']);
        $request->session()->forget(self::PENDING);

        return $this->signIn($request, $user);
    }

    private function link(User $user, string $provider, string $providerUserId, string $email): void
    {
        SocialAccount::query()->updateOrCreate(['user_id' => $user->id, 'provider' => $provider], ['provider_user_id' => $providerUserId, 'email' => $email]);
    }

    private function signIn(Request $request, User $user): RedirectResponse
    {
        if ($user->hasTwoFactorEnabled()) {
            return TwoFactorLoginController::begin($request, $user);
        }

        Auth::login($user, true);
        $request->session()->regenerate();

        return redirect()->intended(route('dashboard', absolute: false));
    }

    private function back(string $message): RedirectResponse
    {
        return redirect()->route('login')->withErrors(['email' => __($message)]);
    }
}
