<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Localization\CatalogService;
use App\Localization\LocaleRegistry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class CatalogController extends Controller
{
    /**
     * Published translation catalog for a client app. Data only — never code.
     */
    public function show(Request $request, string $locale, LocaleRegistry $locales, CatalogService $catalogs): JsonResponse|Response
    {
        if (! $locales->isActive($locale)) {
            throw new ApiException('not_found', 404);
        }

        $catalog = $catalogs->catalog($locale);
        $etag = '"'.$catalog['version'].'"';
        $headers = ['ETag' => $etag, 'Cache-Control' => 'public, max-age=300'];

        if (in_array($etag, $request->getETags(), true)) {
            return new Response(status: 304, headers: $headers);
        }

        return new JsonResponse(['data' => $catalog], 200, $headers, JSON_UNESCAPED_UNICODE);
    }
}
