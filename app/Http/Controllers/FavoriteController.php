<?php

namespace App\Http\Controllers;

use App\Models\Property;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** The heart on a property: a signed-in member keeps it, or lets it go, in their area (/app/favorites). */
class FavoriteController extends Controller
{
    public function toggle(Request $request, Property $property): JsonResponse|RedirectResponse
    {
        abort_unless($property->isPublic(), 404);
        $changes = $request->user()->favoriteProperties()->toggle([$property->id]);
        $favorite = $changes['attached'] !== [];

        return $request->expectsJson()
            ? new JsonResponse(['data' => ['favorite' => $favorite]])
            : back()->with('status', $favorite ? 'favorite-added' : 'favorite-removed');
    }
}
