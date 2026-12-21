<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Notifications\SecurityNotice;
use App\Services\Auth\LoginCodes;
use App\Services\Auth\TawkedException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class PasswordController extends Controller
{
    /**
     * Where a code to set a first password can go: the account's email, and its sign-in phone
     * when phone codes can be sent.
     *
     * @return array<string, string> channel => address
     */
    public static function codeDestinations(User $user): array
    {
        return array_filter([
            'email' => $user->email && $user->hasVerifiedEmail() ? $user->email : null,
            'phone' => $user->login_phone && app(LoginCodes::class)->phoneAvailable() ? $user->login_phone : null,
        ]);
    }

    /** Sends the code for a first password to the address chosen, and remembers where it went. */
    public function sendCode(Request $request, LoginCodes $codes): RedirectResponse
    {
        $user = $request->user();
        abort_if($user->hasOwnPassword(), 404);
        $destinations = self::codeDestinations($user);
        $channel = $request->validate(['channel' => ['required', Rule::in(array_keys($destinations))]])['channel'];

        try {
            $wait = $codes->send($channel, $destinations[$channel], $request->ip());
        } catch (TawkedException) {
            return back()->withErrors(['code' => __('account.password.code_unavailable')], 'updatePassword');
        }
        if ($wait !== null) {
            return back()->withErrors(['code' => __('auth.code_login.wait', ['seconds' => $wait])], 'updatePassword');
        }
        $request->session()->put('password_code', ['channel' => $channel, 'destination' => $destinations[$channel]]);

        return back()->with('status', 'password-code-sent');
    }

    /**
     * Update the user's password.
     */
    public function update(Request $request, LoginCodes $codes): RedirectResponse
    {
        $user = $request->user();
        $first = ! $user->hasOwnPassword();
        // No password yet (Google, Apple or a sign-in code): the code sent to their email or phone, instead of a current password.
        $validated = $request->validateWithBag('updatePassword', [
            'current_password' => $user->hasOwnPassword() ? ['required', 'current_password'] : ['nullable'],
            'code' => $user->hasOwnPassword() ? ['nullable'] : ['required', 'string', 'max:10'],
            'password' => ['required', Password::defaults(), 'confirmed'],
        ]);
        if (! $user->hasOwnPassword()) {
            $sent = $request->session()->get('password_code');
            if (! is_array($sent) || ! $codes->verify($sent['channel'], $sent['destination'], (string) $validated['code'])) {
                return back()->withErrors(['code' => __('auth.code_login.wrong')], 'updatePassword');
            }
            $request->session()->forget('password_code');
        }

        $user->forceFill([
            'password' => Hash::make($validated['password']),
            'password_set_at' => now(),
        ])->save();
        SecurityNotice::send($request->user(), 'password_changed');

        return back()->with('status', 'password-updated')->with('password-created', $first);
    }
}
