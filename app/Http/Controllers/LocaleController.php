<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateLocaleRequest;
use App\Localization\LocalizedUrls;
use Illuminate\Http\RedirectResponse;

class LocaleController extends Controller
{
    /**
     * Keeps the chosen language (session, and the account when signed in) and returns to the
     * same page at its address in that language: a page opened as `?lang=en` (from a search
     * result, say) would otherwise stay in the language its address names.
     */
    public function update(UpdateLocaleRequest $request, LocalizedUrls $urls): RedirectResponse
    {
        $locale = $request->validated('locale');

        $request->session()->put(config('saas.localization.session_key'), $locale);
        $request->user()?->forceFill(['locale' => $locale])->save();

        $previous = url()->previous();

        return str_starts_with($previous, url('/')) ? redirect()->to($urls->for($previous, $locale)) : back();
    }
}
