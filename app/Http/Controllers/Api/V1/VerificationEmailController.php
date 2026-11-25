<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Sends the email verification link again, from the app's "verify your email" notice.
 * Nothing is sent when the address is already verified.
 */
class VerificationEmailController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user->hasVerifiedEmail()) {
            return response()->json(['data' => ['sent' => false, 'verified' => true]]);
        }

        $user->sendEmailVerificationNotification();

        return response()->json(['data' => ['sent' => true, 'verified' => false]], 202);
    }
}
