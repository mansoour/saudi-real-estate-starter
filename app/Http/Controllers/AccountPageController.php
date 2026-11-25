<?php

namespace App\Http\Controllers;

use App\Models\SocialAccount;
use App\Services\Auth\SocialProviders;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * Account pages beside the settings: security (password, two-factor sign-in, sign-in with
 * Google or Apple) and privacy (downloading the data, deleting the account).
 */
class AccountPageController extends Controller
{
    public function security(Request $request, SocialProviders $providers): View
    {
        $user = $request->user();

        return view('account.security', [
            'user' => $user,
            'providers' => $providers->enabled(),
            'linked' => SocialAccount::query()->where('user_id', $user->id)->get()->keyBy('provider'),
        ]);
    }

    public function privacy(Request $request): View
    {
        return view('account.privacy', ['user' => $request->user()]);
    }
}
