<?php

namespace App\Http\Controllers\Admin;

use App\Billing\Entitlements;
use App\Billing\FeatureCatalog;
use App\Http\Controllers\Controller;
use App\Models\Feature;
use App\Services\Audit\AuditLogger;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * The features the site checks (Admin → Features): each switched on or off for everyone, and
 * for a metered one the allowance every member has (empty: unlimited). Core features are
 * always on.
 */
class FeatureController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function index(): View
    {
        return view('admin.features.index', [
            'features' => Feature::query()->whereIn('code', array_keys(FeatureCatalog::FEATURES))->orderBy('sort_order')->orderBy('id')->get(),
        ]);
    }

    public function update(Request $request, Feature $feature, Entitlements $entitlements): RedirectResponse
    {
        abort_unless(FeatureCatalog::has($feature->code), 404);
        $data = $request->validate([
            'is_enabled' => ['boolean'],
            'allowance' => ['nullable', 'integer', 'min:0', 'max:1000000'],
        ]);

        $feature->update([
            'is_enabled' => FeatureCatalog::isCore($feature->code) || $request->boolean('is_enabled'),
            'allowance' => FeatureCatalog::isMetered($feature->code) && isset($data['allowance']) ? (int) $data['allowance'] : null,
        ]);
        $entitlements->forget();
        $this->audit->record('features.updated', $feature, ['enabled' => $feature->is_enabled, 'allowance' => $feature->allowance]);

        return back()->with('status', 'feature-saved');
    }
}
