<?php

namespace App\Http\Controllers\Admin;

use App\Billing\FeatureCatalog;
use App\Http\Controllers\Controller;
use App\Models\Feature;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Subscription;
use App\Services\Audit\AuditLogger;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Plans and what they include. Definitions are edited here; the server applies them
 * (App\Billing\Entitlements). The pricing page shows the public ones.
 */
class PlanController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function index(): View
    {
        return view('admin.plans.index', [
            'plans' => Plan::query()->ordered()->with('features')->withCount(['subscriptions as members_count' => fn ($q) => $q->current()])->get(),
            'features' => Feature::query()->orderBy('sort_order')->orderBy('id')->withCount('plans')->get(),
        ]);
    }

    public function create(): View
    {
        return view('admin.plans.form', ['plan' => new Plan(['currency' => 'SAR', 'is_public' => true]), 'features' => $this->allFeatures()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $plan = DB::transaction(function () use ($request) {
            $plan = Plan::query()->create($this->validated($request));
            $this->syncFeatures($request, $plan);

            return $plan;
        });
        $this->audit->record('plans.created', $plan, ['code' => $plan->code]);

        return redirect()->route('admin.plans.index')->with('status', 'plan-saved');
    }

    public function edit(Plan $plan): View
    {
        return view('admin.plans.form', ['plan' => $plan->load('features'), 'features' => $this->allFeatures()]);
    }

    public function update(Request $request, Plan $plan): RedirectResponse
    {
        DB::transaction(function () use ($request, $plan) {
            $plan->update($this->validated($request, $plan));
            $this->syncFeatures($request, $plan);
        });
        $this->audit->record('plans.updated', $plan, ['code' => $plan->code, 'is_free' => $plan->is_free, 'prices' => $plan->offeredPrices(), 'on_sale' => $plan->on_sale]);

        return redirect()->route('admin.plans.index')->with('status', 'plan-saved');
    }

    /**
     * Only a plan nobody has ever been on can be deleted; otherwise take it off sale.
     */
    public function destroy(Plan $plan): RedirectResponse
    {
        if ($plan->is_default || Subscription::query()->where('plan_id', $plan->id)->exists() || Payment::query()->where('plan_id', $plan->id)->exists()) {
            return back()->with('status', 'plan-in-use');
        }

        $plan->delete();
        $this->audit->record('plans.deleted', null, ['code' => $plan->code]);

        return redirect()->route('admin.plans.index')->with('status', 'plan-deleted');
    }

    public function storeFeature(Request $request): RedirectResponse
    {
        $feature = Feature::query()->create($this->validatedFeature($request));
        $this->audit->record('features.created', $feature, ['code' => $feature->code]);

        return redirect()->route('admin.plans.index')->with('status', 'feature-saved');
    }

    public function updateFeature(Request $request, Feature $feature): RedirectResponse
    {
        $feature->update($this->validatedFeature($request, $feature));
        $this->audit->record('features.updated', $feature, ['code' => $feature->code]);

        return redirect()->route('admin.plans.index')->with('status', 'feature-saved');
    }

    /**
     * Switches a feature on or off for everyone. Core features stay on.
     */
    public function switchFeature(Request $request, Feature $feature): RedirectResponse
    {
        abort_if(FeatureCatalog::isCore($feature->code), 422);
        $data = $request->validate(['is_enabled' => ['required', 'boolean']]);

        $feature->update(['is_enabled' => (bool) $data['is_enabled']]);
        $this->audit->record($feature->is_enabled ? 'features.switched_on' : 'features.switched_off', $feature, ['code' => $feature->code]);

        return redirect()->route('admin.plans.index')->with('status', $feature->is_enabled ? 'feature-on' : 'feature-off');
    }

    /**
     * Only features the application does not check can be deleted; switch the others off.
     */
    public function destroyFeature(Feature $feature): RedirectResponse
    {
        if (FeatureCatalog::has($feature->code)) {
            return back()->with('status', 'feature-in-use');
        }

        $feature->delete();
        $this->audit->record('features.deleted', null, ['code' => $feature->code]);

        return redirect()->route('admin.plans.index')->with('status', 'feature-deleted');
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?Plan $plan = null): array
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:40', 'regex:/^[a-z0-9][a-z0-9_-]*$/', Rule::unique('plans', 'code')->ignore($plan?->id)],
            ...Plan::localizedRules('name'),
            ...Plan::localizedRules('description', required: false, max: 2000),
            'is_free' => ['boolean'],
            'prices' => ['array'],
            'prices.*.price' => ['nullable', 'numeric', 'min:0', 'max:99999'],
            'prices.*.active' => ['boolean'],
            'currency' => ['required', 'string', 'size:3', 'alpha'],
            'discount' => ['nullable', 'array'],
            'discount.percent' => ['nullable', 'integer', 'min:0', 'max:90'],
            'discount.starts_on' => ['nullable', 'date_format:Y-m-d'],
            'discount.ends_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:discount.starts_on'],
            'discount.label' => ['nullable', 'array'],
            'discount.label.*' => ['nullable', 'string', 'max:60'],
            'is_public' => ['boolean'],
            'on_sale' => ['boolean'],
            'is_featured' => ['boolean'],
            'is_default' => ['boolean'],
            'trial_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:999'],
        ], ['code.regex' => __('admin.plans.code_invalid')]);

        $data['currency'] = strtoupper($data['currency']);
        $data['sort_order'] = (int) ($data['sort_order'] ?? 0);
        $data['trial_days'] = $request->boolean('is_free') ? 0 : (int) ($data['trial_days'] ?? 0);
        foreach (['is_free', 'is_public', 'on_sale', 'is_featured', 'is_default'] as $flag) {
            $data[$flag] = $request->boolean($flag);
        }

        // A price per billing period; empty means not set yet, unticked means not offered.
        $prices = [];
        foreach (array_keys(Plan::PERIODS) as $period) {
            $price = $request->input("prices.{$period}.price");
            $prices[$period] = [
                'price' => $price === null || $price === '' ? null : round((float) $price, 2),
                'active' => $request->boolean("prices.{$period}.active"),
            ];
        }
        $data['prices'] = $data['is_free'] ? null : $prices;

        // A discount only when it takes something off.
        $percent = (int) ($data['discount']['percent'] ?? 0);
        $data['discount'] = $data['is_free'] || $percent <= 0 ? null : [
            'percent' => $percent,
            'starts_on' => $data['discount']['starts_on'] ?? null,
            'ends_on' => $data['discount']['ends_on'] ?? null,
            'label' => array_filter((array) ($data['discount']['label'] ?? []), 'filled'),
        ];

        // One default plan: choosing a new one releases the old.
        if ($data['is_default']) {
            Plan::query()->where('is_default', true)->when($plan, fn ($q) => $q->whereKeyNot($plan->id))->update(['is_default' => false]);
        }

        return $data;
    }

    private function syncFeatures(Request $request, Plan $plan): void
    {
        $data = $request->validate([
            'features' => ['array'],
            'features.*.included' => ['boolean'],
            'features.*.allowance' => ['nullable', 'integer', 'min:0', 'max:1000000'],
        ]);

        $sync = [];
        foreach ($data['features'] ?? [] as $featureId => $settings) {
            if (! empty($settings['included'])) {
                $sync[(int) $featureId] = ['allowance' => isset($settings['allowance']) && $settings['allowance'] !== '' ? (int) $settings['allowance'] : null];
            }
        }

        $plan->features()->sync(array_intersect_key($sync, array_flip(Feature::query()->pluck('id')->all())));
    }

    /**
     * @return array<string, mixed>
     */
    private function validatedFeature(Request $request, ?Feature $feature = null): array
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:40', 'regex:/^[a-z0-9][a-z0-9_-]*$/', Rule::unique('features', 'code')->ignore($feature?->id),
                // A code the application checks never changes.
                ...($feature && FeatureCatalog::has($feature->code) ? [Rule::in([$feature->code])] : [])],
            ...Feature::localizedRules('name'),
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:999'],
        ], ['code.regex' => __('admin.plans.code_invalid')]);
        $data['sort_order'] = (int) ($data['sort_order'] ?? 0);

        return $data;
    }

    private function allFeatures()
    {
        return Feature::query()->orderBy('sort_order')->orderBy('id')->get();
    }
}
