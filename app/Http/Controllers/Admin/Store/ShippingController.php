<?php

namespace App\Http\Controllers\Admin\Store;

use App\Http\Controllers\Controller;
use App\Models\ShippingMethod;
use App\Models\ShippingZone;
use App\Models\StoreCarrier;
use App\Services\Audit\AuditLogger;
use App\Support\Countries;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Shipping on one page: zones (countries, optionally only some cities) with their methods
 * (flat, by weight or free, free above an amount, delivery days, cash on delivery and its fee,
 * pickup), and the carriers with their tracking links.
 */
class ShippingController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function index(): View
    {
        return view('admin.store.shipping', [
            'zones' => ShippingZone::query()->with('methods.carrier')->orderBy('sort_order')->orderBy('id')->get(),
            'carriers' => StoreCarrier::query()->orderBy('sort_order')->orderBy('id')->get(),
            'countries' => collect(Countries::options())->mapWithKeys(fn (array $country) => [$country['code'] => $country['name']])->all(),
        ]);
    }

    public function storeZone(Request $request): RedirectResponse
    {
        $zone = ShippingZone::query()->create($this->zoneData($request));
        $this->audit->record('store.shipping_zone_created', $zone);

        return redirect()->to(route('admin.store.shipping.index').'#zone-'.$zone->id)->with('status', 'saved');
    }

    public function updateZone(Request $request, ShippingZone $zone): RedirectResponse
    {
        $zone->update($this->zoneData($request));
        $this->audit->record('store.shipping_zone_updated', $zone);

        return redirect()->to(route('admin.store.shipping.index').'#zone-'.$zone->id)->with('status', 'saved');
    }

    public function destroyZone(ShippingZone $zone): RedirectResponse
    {
        $this->audit->record('store.shipping_zone_deleted', $zone);
        $zone->delete();

        return redirect()->route('admin.store.shipping.index')->with('status', 'deleted');
    }

    public function storeMethod(Request $request, ShippingZone $zone): RedirectResponse
    {
        $method = $zone->methods()->create($this->methodData($request));
        $this->audit->record('store.shipping_method_created', $method);

        return redirect()->to(route('admin.store.shipping.index').'#zone-'.$zone->id)->with('status', 'saved');
    }

    public function updateMethod(Request $request, ShippingMethod $method): RedirectResponse
    {
        $method->update($this->methodData($request));
        $this->audit->record('store.shipping_method_updated', $method);

        return redirect()->to(route('admin.store.shipping.index').'#zone-'.$method->shipping_zone_id)->with('status', 'saved');
    }

    public function destroyMethod(ShippingMethod $method): RedirectResponse
    {
        $this->audit->record('store.shipping_method_deleted', $method);
        $method->delete();

        return redirect()->to(route('admin.store.shipping.index').'#zone-'.$method->shipping_zone_id)->with('status', 'deleted');
    }

    public function storeCarrier(Request $request): RedirectResponse
    {
        StoreCarrier::query()->create($this->carrierData($request));

        return redirect()->to(route('admin.store.shipping.index').'#carriers')->with('status', 'saved');
    }

    public function updateCarrier(Request $request, StoreCarrier $carrier): RedirectResponse
    {
        $carrier->update($this->carrierData($request));

        return redirect()->to(route('admin.store.shipping.index').'#carriers')->with('status', 'saved');
    }

    public function destroyCarrier(StoreCarrier $carrier): RedirectResponse
    {
        $carrier->delete();

        return redirect()->to(route('admin.store.shipping.index').'#carriers')->with('status', 'deleted');
    }

    /** @return array<string, mixed> */
    private function zoneData(Request $request): array
    {
        $data = $request->validate([
            ...ShippingZone::localizedRules('name', max: 80),
            'countries' => ['required', 'array', 'min:1'],
            'countries.*' => ['string', 'size:2', Rule::in(Countries::CODES)],
            'cities' => ['nullable', 'string', 'max:5000'],
            'is_active' => ['boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:1000'],
        ]);

        return [
            'name' => $data['name'],
            'countries' => array_values(array_unique(array_map('strtoupper', $data['countries']))),
            'cities' => array_values(array_filter(array_map('trim', preg_split('/[\n,،]+/u', (string) ($data['cities'] ?? '')) ?: []))) ?: null,
            'is_active' => $request->boolean('is_active'),
            'sort_order' => (int) ($data['sort_order'] ?? 0),
        ];
    }

    /** @return array<string, mixed> */
    private function methodData(Request $request): array
    {
        $data = $request->validate([
            ...ShippingMethod::localizedRules('name', max: 80),
            ...ShippingMethod::localizedRules('description', required: false, max: 200),
            'store_carrier_id' => ['nullable', 'integer', Rule::exists('store_carriers', 'id')],
            'rate_type' => ['required', Rule::in(ShippingMethod::RATE_TYPES)],
            'price' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'per_kg' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'free_over' => ['nullable', 'numeric', 'min:0', 'max:10000000'],
            'min_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'max_days' => ['nullable', 'integer', 'min:0', 'max:365', 'gte:min_days'],
            'cod_allowed' => ['boolean'],
            'cod_fee' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'is_pickup' => ['boolean'],
            'is_active' => ['boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:1000'],
        ]);

        return [
            ...$data,
            'price' => (float) ($data['price'] ?? 0),
            'cod_fee' => (float) ($data['cod_fee'] ?? 0),
            'cod_allowed' => $request->boolean('cod_allowed'),
            'is_pickup' => $request->boolean('is_pickup'),
            'is_active' => $request->boolean('is_active'),
            'sort_order' => (int) ($data['sort_order'] ?? 0),
        ];
    }

    /** @return array<string, mixed> */
    private function carrierData(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'tracking_url' => ['nullable', 'url:https,http', 'max:300'],
            'is_active' => ['boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:1000'],
        ]);

        return [...$data, 'is_active' => $request->boolean('is_active'), 'sort_order' => (int) ($data['sort_order'] ?? 0)];
    }
}
