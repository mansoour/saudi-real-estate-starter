<?php

namespace App\Http\Controllers;

use App\Models\ExtensionRemoval;
use App\Models\ExtensionRemovalReason;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * The page Chrome opens when the extension is removed: why, in a few ticks and an optional
 * note. Nothing is required; the extension sends only its version and language in the address.
 */
class ExtensionRemovalController extends Controller
{
    public function show(Request $request): View
    {
        return view('public.extension-removed', [
            'reasons' => ExtensionRemovalReason::query()->ordered()->get(),
            'version' => $this->version($request->query('v')),
            'sent' => session('status') === 'removal-sent',
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $offered = ExtensionRemovalReason::query()->pluck('key')->all();
        $data = $request->validate([
            'reasons' => ['required', 'array', 'min:1', 'max:'.max(1, count($offered))],
            'reasons.*' => ['string', Rule::in($offered)],
            'comment' => ['nullable', 'string', 'max:1000'],
            'version' => ['nullable', 'string', 'max:20'],
            // Left empty by people; bots fill every field.
            'website' => ['prohibited'],
        ]);

        ExtensionRemoval::query()->create([
            'user_id' => $request->user()?->id,
            'reasons' => array_values(array_unique($data['reasons'])),
            'comment' => filled($data['comment'] ?? null) ? trim($data['comment']) : null,
            'version' => $this->version($data['version'] ?? null),
            'locale' => app()->getLocale(),
        ]);

        return redirect()->route('extension.removed')->with('status', 'removal-sent');
    }

    /** "1.0.0": the extension's version as it sent it, or nothing. */
    private function version(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^\d{1,3}\.\d{1,3}\.\d{1,3}$/', $value) ? $value : null;
    }
}
