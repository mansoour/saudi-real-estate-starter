<?php

namespace App\Http\Controllers;

use App\Enums\Permission;
use App\Http\Middleware\EnsureAdminTwoFactor;
use App\Http\Requests\Admin\TwoFactorCodeRequest;
use App\Models\User;
use App\Services\Security\TwoFactorService;
use App\Settings\SettingsService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Two-factor sign-in from the account page: turn on with an authenticator app, see new
 * recovery codes, turn off with the password. Members may use it when Settings → Security
 * allows; staff always may.
 */
class TwoFactorSettingsController extends Controller
{
    private const PENDING_SECRET = 'account_mfa.pending_secret';

    public function __construct(
        private readonly TwoFactorService $twoFactor,
        private readonly SettingsService $settings,
    ) {}

    public function setup(Request $request): View|RedirectResponse
    {
        $user = $request->user();
        abort_unless($this->allowed($user), 404);

        if ($user->hasTwoFactorEnabled()) {
            return redirect()->route('account.security');
        }

        $secret = $request->session()->get(self::PENDING_SECRET) ?? $this->twoFactor->newSecret();
        $request->session()->put(self::PENDING_SECRET, $secret);

        return view('admin.mfa.setup', [
            'qrCode' => $this->twoFactor->qrCodeSvg($user, $secret),
            'secret' => trim(chunk_split($secret, 4, ' ')),
            'intro' => __('auth.two_factor.setup_intro'),
            'confirmUrl' => route('two-factor.confirm'),
        ]);
    }

    public function confirm(TwoFactorCodeRequest $request): RedirectResponse
    {
        $user = $request->user();
        $secret = $request->session()->get(self::PENDING_SECRET);
        abort_unless($this->allowed($user), 404);

        if ($user->hasTwoFactorEnabled() || ! is_string($secret)) {
            return redirect()->route('two-factor.setup');
        }

        $codes = $this->twoFactor->confirm($user, $secret, $request->validated('code'));

        if ($codes === null) {
            throw ValidationException::withMessages(['code' => __('admin.mfa.invalid_code')]);
        }

        $request->session()->forget(self::PENDING_SECRET);
        $request->session()->put(EnsureAdminTwoFactor::SESSION_KEY, $user->getKey());

        return $codes === []
            ? redirect()->route('account.security')->with('status', 'two-factor-enabled')
            : redirect()->route('two-factor.recovery-codes')->with('recovery_codes', $codes);
    }

    public function recoveryCodes(Request $request): View|RedirectResponse
    {
        $codes = $request->session()->get('recovery_codes');

        if (! is_array($codes)) {
            return redirect()->route('account.security');
        }

        return view('admin.mfa.recovery-codes', ['codes' => $codes, 'doneUrl' => route('account.security')]);
    }

    public function regenerate(Request $request): RedirectResponse
    {
        abort_unless($request->user()->hasTwoFactorEnabled() && $this->twoFactor->recoveryCodesEnabled(), 404);

        return redirect()->route('two-factor.recovery-codes')->with('recovery_codes', $this->twoFactor->regenerateRecoveryCodes($request->user()));
    }

    public function destroy(Request $request): RedirectResponse
    {
        $request->validateWithBag('twoFactor', ['password' => ['required', 'current_password']]);
        $user = $request->user();

        if ($this->requiredFor($user)) {
            throw ValidationException::withMessages(['password' => __('auth.two_factor.required_for_staff')])->errorBag('twoFactor');
        }

        $this->twoFactor->reset($user, 'account');

        return redirect()->route('account.security')->with('status', 'two-factor-disabled');
    }

    private function allowed(User $user): bool
    {
        return $this->settings->get('security.member_two_factor') || $user->can(Permission::AdminAccess->value);
    }

    /** Staff cannot turn it off while administration requires it. */
    private function requiredFor(User $user): bool
    {
        return $this->settings->get('security.admin_two_factor_required') && $user->can(Permission::AdminAccess->value);
    }
}
