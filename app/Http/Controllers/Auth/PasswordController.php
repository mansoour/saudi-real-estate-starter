<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Notifications\SecurityNotice;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

class PasswordController extends Controller
{
    /**
     * Update the user's password.
     */
    public function update(Request $request): RedirectResponse
    {
        $user = $request->user();
        // An account made with Google or Apple has no password the member knows: they create one.
        $validated = $request->validateWithBag('updatePassword', [
            'current_password' => $user->hasOwnPassword() ? ['required', 'current_password'] : ['nullable'],
            'password' => ['required', Password::defaults(), 'confirmed'],
        ]);

        $user->forceFill([
            'password' => Hash::make($validated['password']),
            'password_set_at' => now(),
        ])->save();
        $user->endExtensionSessions();
        SecurityNotice::send($request->user(), 'password_changed');

        return back()->with('status', 'password-updated');
    }
}
