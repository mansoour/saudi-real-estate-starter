<?php

namespace App\Http\Controllers\Api\V1;

use App\Extension\ExtensionPairingService;
use App\Http\Controllers\Controller;
use App\Models\ExtensionPairing;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ExtensionPairingController extends Controller
{
    public function __construct(private readonly ExtensionPairingService $pairings) {}

    /**
     * Called by the extension before sign-in. The secret is returned only here.
     */
    public function store(Request $request): JsonResponse
    {
        $input = $request->validate([
            'extension_version' => ['nullable', 'string', 'max:20', 'regex:/^[0-9A-Za-z.\-]+$/'],
            'platform' => ['nullable', 'string', 'max:40'],
        ]);

        ['pairing' => $pairing, 'secret' => $secret] = $this->pairings->start($input['extension_version'] ?? null, $input['platform'] ?? null);

        return response()->json(['data' => [
            'pairing_id' => $pairing->id,
            'user_code' => substr($pairing->user_code, 0, 4).'-'.substr($pairing->user_code, 4),
            'secret' => $secret,
            'expires_at' => $pairing->expires_at->toIso8601String(),
            'interval' => ExtensionPairingService::POLL_SECONDS,
            'approve_url' => route('dashboard', ['path' => 'devices']),
        ]], 201);
    }

    /**
     * Polled by the extension with its secret: pending, or the token exactly once.
     */
    public function token(Request $request, ExtensionPairing $pairing): JsonResponse
    {
        $secret = $request->validate(['secret' => ['required', 'string', 'size:64']])['secret'];

        return response()->json(['data' => $this->pairings->exchange($pairing, $secret)]);
    }

    /**
     * The signed-in member approves the code shown in their own extension.
     */
    public function approve(Request $request): JsonResponse
    {
        $input = $request->validate([
            'user_code' => ['required', 'string', 'max:20'],
            'confirmed' => ['required', 'accepted'],
        ]);

        $pairing = $this->pairings->approve($request->user(), $input['user_code']);

        return response()->json(['data' => [
            'extension_version' => $pairing->extension_version,
            'platform' => $pairing->platform,
        ]]);
    }
}
