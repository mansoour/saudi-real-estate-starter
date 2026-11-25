<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ApiException;
use App\Extension\ExtensionPairingService;
use App\Http\Controllers\Controller;
use App\Models\ExtensionPairing;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Connected devices: the member's paired extensions, with revocation.
 */
class DeviceController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $tokens = $request->user()->tokens()->where('name', ExtensionPairingService::TOKEN_NAME)->latest('id')->get();
        $pairings = ExtensionPairing::query()->whereIn('token_id', $tokens->modelKeys())->get()->keyBy('token_id');

        return response()->json(['data' => $tokens->map(fn (PersonalAccessToken $token) => [
            'id' => $token->id,
            'kind' => 'chrome_extension',
            'extension_version' => $pairings->get($token->id)?->extension_version,
            'platform' => $pairings->get($token->id)?->platform,
            'connected_at' => $token->created_at?->toIso8601String(),
            'last_used_at' => $token->last_used_at?->toIso8601String(),
            'expires_at' => $token->expires_at?->toIso8601String(),
            'expired' => $token->expires_at?->isPast() ?? false,
        ])->values()]);
    }

    public function destroy(Request $request, int $device, ExtensionPairingService $pairings): Response
    {
        $token = $request->user()->tokens()->where('name', ExtensionPairingService::TOKEN_NAME)->whereKey($device)->first();

        if (! $token) {
            throw new ApiException('not_found', 404);
        }

        $pairings->revoke($request->user(), $token);

        return response()->noContent();
    }
}
