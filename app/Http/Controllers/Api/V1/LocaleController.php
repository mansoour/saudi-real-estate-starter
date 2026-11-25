<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateLocaleRequest;
use App\Localization\LocaleRegistry;
use Illuminate\Http\JsonResponse;

class LocaleController extends Controller
{
    /**
     * Stores the interface language: on the account when signed in, and in the
     * session for browser visitors who have not signed in yet.
     */
    public function update(UpdateLocaleRequest $request, LocaleRegistry $locales): JsonResponse
    {
        $locale = $request->validated('locale');

        if ($request->hasSession()) {
            $request->session()->put(config('saas.localization.session_key'), $locale);
        }

        $request->user('sanctum')?->forceFill(['locale' => $locale])->save();

        return new JsonResponse(['data' => [
            'locale' => $locale,
            'direction' => $locales->direction($locale),
        ]]);
    }
}
