<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\MemberRequestResource;
use App\Http\Resources\PropertyCardResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The member area's overview: how many properties they keep and requests they sent, the
 * latest of each.
 */
class DashboardController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user();
        $requests = $user->propertyRequests();

        return new JsonResponse(['data' => [
            'favorites' => [
                'count' => $user->favoriteProperties()->count(),
                'latest' => PropertyCardResource::collection($user->favoriteProperties()->with('images')->orderByPivot('created_at', 'desc')->limit(3)->get())->resolve($request),
            ],
            'requests' => [
                'count' => (clone $requests)->count(),
                'open' => (clone $requests)->open()->count(),
                'latest' => MemberRequestResource::collection((clone $requests)->with('property')->latest('id')->limit(3)->get())->resolve($request),
            ],
        ]]);
    }
}
