<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreLocaleRequest;
use App\Localization\LocaleRegistry;
use App\Models\Locale;
use App\Services\Translations\TranslationWorkflowService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

class LocaleManagementController extends Controller
{
    public function __construct(private readonly TranslationWorkflowService $workflow) {}

    public function store(StoreLocaleRequest $request): RedirectResponse
    {
        $locale = $this->workflow->createLocale($request->validated(), $request->user());

        return redirect()->route('admin.translations.edit', $locale)->with('status', 'locale-created');
    }

    public function update(Request $request, Locale $locale): RedirectResponse
    {
        $request->validate(['active' => ['required', 'boolean']]);

        try {
            $main = $this->workflow->setActive($locale, $request->boolean('active'), $request->user());
        } catch (InvalidArgumentException) {
            return back()->with('status', 'last-locale');
        }

        if ($main !== null) {
            return back()->with('status', 'main-locale-moved')->with('status_params', ['language' => app(LocaleRegistry::class)->find($main)['native_name'] ?? $main]);
        }

        return back()->with('status', $request->boolean('active') ? 'locale-activated' : 'locale-deactivated');
    }
}
