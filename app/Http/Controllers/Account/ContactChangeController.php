<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Notifications\SecurityNotice;
use App\Services\Auth\LoginCodes;
use App\Services\Auth\TawkedException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Changing the account's email or phone (Account settings). Only with a password: a member
 * without one adds it first (Security, with a code). The current password proves it is them,
 * then a code sent to the new email or phone proves it is theirs. The old email hears about
 * the change, and a new phone also becomes the number to sign in with.
 */
class ContactChangeController extends Controller
{
    private const SESSION = 'contact_change';

    public function __construct(private readonly LoginCodes $codes) {}

    /** Checks the password and the new address, and sends the code there. */
    public function send(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->hasOwnPassword(), 403);

        $field = $request->validate(['field' => ['required', Rule::in(['email', 'phone'])]])['field'];
        if ($field === 'phone') {
            $request->merge(['value' => LoginCodes::normalize('phone', (string) $request->input('value')) ?? $request->input('value')]);
        }
        $data = $request->validateWithBag('contactChange', [
            'value' => $field === 'email'
                ? ['required', 'string', 'lowercase', 'email', 'max:255', Rule::unique(User::class, 'email')->ignore($user->id)]
                : ['required', 'string', 'regex:/^\+[1-9]\d{7,14}$/', Rule::unique(User::class, 'login_phone')->ignore($user->id)],
            'current_password' => ['required', 'current_password'],
        ]);
        $current = $field === 'email' ? $user->email : ($user->login_phone ?: $user->phone);
        if ($data['value'] === $current) {
            throw ValidationException::withMessages(['value' => __('account.contact.same')])->errorBag('contactChange');
        }
        if ($field === 'phone' && ! $this->codes->phoneAvailable()) {
            throw ValidationException::withMessages(['value' => __('account.contact.phone_unavailable')])->errorBag('contactChange');
        }

        try {
            $wait = $this->codes->send($field, $data['value'], $request->ip());
        } catch (TawkedException) {
            throw ValidationException::withMessages(['value' => __('account.password.code_unavailable')])->errorBag('contactChange');
        }
        if ($wait !== null) {
            throw ValidationException::withMessages(['value' => __('auth.code_login.wait', ['seconds' => $wait])])->errorBag('contactChange');
        }
        $request->session()->put(self::SESSION, ['field' => $field, 'value' => $data['value']]);

        return back()->with('status', 'contact-code-sent');
    }

    /** The code from the new address: the change is made. */
    public function confirm(Request $request): RedirectResponse
    {
        $user = $request->user();
        $pending = $request->session()->get(self::SESSION);
        abort_unless($user->hasOwnPassword() && is_array($pending), 404);
        $code = (string) $request->validateWithBag('contactChange', ['code' => ['required', 'string', 'max:10']])['code'];

        if (! $this->codes->verify($pending['field'], $pending['value'], $code)) {
            throw ValidationException::withMessages(['code' => __('auth.code_login.wrong')])->errorBag('contactChange');
        }

        if ($pending['field'] === 'email') {
            // Told at the address it is leaving, before it changes.
            SecurityNotice::send($user, 'email_changed', ['email' => $pending['value']]);
            $user->forceFill(['email' => $pending['value'], 'email_verified_at' => now()])->save();
        } else {
            $user->forceFill(['phone' => $pending['value'], 'login_phone' => $pending['value']])->save();
            SecurityNotice::send($user, 'phone_changed', ['phone' => $pending['value']]);
        }
        $request->session()->forget(self::SESSION);

        return back()->with('status', 'contact-updated')->with('contact-field', $pending['field']);
    }

    /** Stops a change half-way: nothing is changed. */
    public function cancel(Request $request): RedirectResponse
    {
        $request->session()->forget(self::SESSION);

        return back();
    }
}
