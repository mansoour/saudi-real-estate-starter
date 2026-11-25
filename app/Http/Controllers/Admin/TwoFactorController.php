<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Middleware\EnsureAdminTwoFactor;
use App\Http\Requests\Admin\TwoFactorCodeRequest;
use App\Services\Security\TwoFactorService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class TwoFactorController extends Controller
{
    private const PENDING_SECRET = 'admin_mfa.pending_secret';

    public function __construct(private readonly TwoFactorService $twoFactor) {}

    public function setup(Request $request): View|RedirectResponse
    {
        $user = $request->user();

        if ($user->hasTwoFactorEnabled()) {
            return redirect()->route('admin.dashboard');
        }

        // The secret stays in the session until confirmed, so an abandoned setup changes nothing.
        $secret = $request->session()->get(self::PENDING_SECRET) ?? $this->twoFactor->newSecret();
        $request->session()->put(self::PENDING_SECRET, $secret);

        return view('admin.mfa.setup', [
            'qrCode' => $this->twoFactor->qrCodeSvg($user, $secret),
            'secret' => trim(chunk_split($secret, 4, ' ')),
        ]);
    }

    public function confirm(TwoFactorCodeRequest $request): RedirectResponse
    {
        $user = $request->user();
        $secret = $request->session()->get(self::PENDING_SECRET);

        if ($user->hasTwoFactorEnabled() || ! is_string($secret)) {
            return redirect()->route('admin.mfa.setup');
        }

        $codes = $this->twoFactor->confirm($user, $secret, $request->validated('code'));

        if ($codes === null) {
            throw ValidationException::withMessages(['code' => __('admin.mfa.invalid_code')]);
        }

        $request->session()->forget(self::PENDING_SECRET);
        $this->markPassed($request);

        if ($codes === []) {
            return redirect()->intended(route('admin.dashboard'));
        }

        return redirect()->route('admin.mfa.recovery-codes')->with('recovery_codes', $codes);
    }

    public function challenge(Request $request): View|RedirectResponse
    {
        if (! $request->user()->hasTwoFactorEnabled()) {
            return redirect()->route('admin.mfa.setup');
        }

        return view('admin.mfa.challenge');
    }

    public function verify(TwoFactorCodeRequest $request): RedirectResponse
    {
        if (! $this->twoFactor->verify($request->user(), $request->validated('code'))) {
            throw ValidationException::withMessages(['code' => __('admin.mfa.invalid_code')]);
        }

        $this->markPassed($request);

        return redirect()->intended(route('admin.dashboard'));
    }

    public function recoveryCodes(Request $request): View|RedirectResponse
    {
        $codes = $request->session()->get('recovery_codes');

        if (! is_array($codes)) {
            return redirect()->route('admin.dashboard');
        }

        return view('admin.mfa.recovery-codes', ['codes' => $codes]);
    }

    public function regenerateRecoveryCodes(Request $request): RedirectResponse
    {
        abort_unless($this->twoFactor->recoveryCodesEnabled(), 404);
        $codes = $this->twoFactor->regenerateRecoveryCodes($request->user());

        return redirect()->route('admin.mfa.recovery-codes')->with('recovery_codes', $codes);
    }

    private function markPassed(Request $request): void
    {
        $request->session()->regenerate();
        $request->session()->put(EnsureAdminTwoFactor::SESSION_KEY, $request->user()->getKey());
    }
}
