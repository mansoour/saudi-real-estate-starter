<?php

namespace App\Http\Controllers\Admin;

use App\Billing\FeatureCatalog;
use App\Http\Controllers\Controller;
use App\Models\Feature;
use App\Models\UsagePack;
use App\Services\Audit\AuditLogger;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Extra-use pricing (Admin → Billing → Extra uses), worked out like plan prices: a price per
 * single use for each limited feature, and packs of so many uses with a discount. A pack's
 * price is the uses times the price per use, less the discount, and is worked out again when
 * the price per use changes. Members see the packs for features their plan limits on the
 * Extra uses page.
 */
class UsagePackController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function index(): View
    {
        return view('admin.usage-packs.index', [
            'packs' => UsagePack::query()->withCount(['payments' => fn ($q) => $q->where('status', 'paid')])->orderBy('feature_code')->orderBy('sort_order')->orderBy('amount')->get(),
            'features' => $this->features(),
        ]);
    }

    /** The price per use of each feature; the packs' prices follow. */
    public function prices(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'prices' => ['array'],
            'prices.*' => ['nullable', 'numeric', 'min:0.01', 'max:10000'],
        ]);

        foreach ($this->features() as $code => $feature) {
            $price = $data['prices'][$code] ?? null;
            $feature->update(['extra_use_price' => $price === null || $price === '' ? null : round((float) $price, 2)]);
            UsagePack::query()->where('feature_code', $code)->get()->each(fn (UsagePack $pack) => $feature->extra_use_price === null
                ? $pack->update(['is_active' => false])
                : $pack->update(['price' => UsagePack::priceFor($pack->amount, (float) $feature->extra_use_price, $pack->discount_percent)]));
        }
        $this->audit->record('usage_packs.prices_updated', null, ['prices' => $this->features()->map->extra_use_price->all()]);

        return redirect()->route('admin.usage-packs.index')->with('status', 'prices-saved');
    }

    public function store(Request $request): RedirectResponse
    {
        $pack = UsagePack::query()->create($this->validated($request));
        $this->audit->record('usage_packs.created', $pack, ['feature' => $pack->feature_code, 'amount' => $pack->amount, 'price' => (string) $pack->price]);

        return redirect()->route('admin.usage-packs.index')->with('status', 'saved');
    }

    public function update(Request $request, UsagePack $usagePack): RedirectResponse
    {
        $usagePack->update($this->validated($request));
        $this->audit->record('usage_packs.updated', $usagePack, ['amount' => $usagePack->amount, 'price' => (string) $usagePack->price, 'active' => $usagePack->is_active]);

        return redirect()->route('admin.usage-packs.index')->with('status', 'saved');
    }

    /** Payments for it keep their record (the pack link is cleared); uses already bought stay. */
    public function destroy(UsagePack $usagePack): RedirectResponse
    {
        $usagePack->delete();
        $this->audit->record('usage_packs.deleted', null, ['feature' => $usagePack->feature_code, 'amount' => $usagePack->amount]);

        return redirect()->route('admin.usage-packs.index')->with('status', 'deleted');
    }

    /**
     * The features packs can be sold for, by code, with their price per use.
     *
     * @return Collection<string, Feature>
     */
    private function features(): Collection
    {
        return Feature::query()->whereIn('code', FeatureCatalog::packable())->orderBy('sort_order')->get()->keyBy('code');
    }

    /**
     * @return array<string, mixed>
     *
     * @throws ValidationException when the feature has no price per use yet
     */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'feature_code' => ['required', Rule::in(FeatureCatalog::packable())],
            'amount' => ['required', 'integer', 'min:1', 'max:10000'],
            'discount_percent' => ['nullable', 'integer', 'min:0', 'max:90'],
            'is_active' => ['boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:999'],
        ]);
        $perUse = $this->features()->get($data['feature_code'])?->extra_use_price;
        if ($perUse === null) {
            throw ValidationException::withMessages(['feature_code' => __('admin.usage_packs.errors.no_price')]);
        }
        $discount = (int) ($data['discount_percent'] ?? 0);

        return [
            ...$data,
            'discount_percent' => $discount,
            'price' => UsagePack::priceFor((int) $data['amount'], (float) $perUse, $discount),
            'is_active' => $request->boolean('is_active'),
            'sort_order' => (int) ($data['sort_order'] ?? 0),
        ];
    }
}
