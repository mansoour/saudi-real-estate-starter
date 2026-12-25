<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Resources\MemberPaymentResource;
use App\Http\Resources\MemberRequestDetailResource;
use App\Http\Resources\MemberRequestResource;
use App\Http\Resources\PropertyCardResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/**
 * The member's area (/app): the properties they keep and the requests they sent, only their own.
 */
class MemberPropertyController extends Controller
{
    public function favorites(Request $request): AnonymousResourceCollection
    {
        return PropertyCardResource::collection(
            $request->user()->favoriteProperties()->with('images')->orderByPivot('created_at', 'desc')->paginate(24)
        );
    }

    public function forget(Request $request, int $property): Response
    {
        $request->user()->favoriteProperties()->detach($property);

        return response()->noContent();
    }

    public function requests(Request $request): AnonymousResourceCollection
    {
        return MemberRequestResource::collection(
            $request->user()->propertyRequests()->with('property')->latest('id')->paginate(30)
        );
    }

    /** One of the member's own requests in full; someone else's is not found. */
    public function request(Request $request, int $propertyRequest): MemberRequestDetailResource
    {
        $item = $request->user()->propertyRequests()->with(['property', 'listedProperty', 'paymentAccount', 'paidInstalment', 'events'])->find($propertyRequest);
        if (! $item) {
            throw new ApiException('not_found', 404);
        }

        return new MemberRequestDetailResource($item);
    }

    /** What the member paid or owes for their requests (deposits, fees, refunds), newest first. */
    public function payments(Request $request): AnonymousResourceCollection
    {
        return MemberPaymentResource::collection(
            $request->user()->propertyRequests()->whereNotNull('payment_status')->with(['paymentAccount', 'paidInstalment'])->latest('id')->paginate(30)
        );
    }
}
