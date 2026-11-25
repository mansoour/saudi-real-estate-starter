<?php

namespace App\Http\Controllers\Admin\Store;

use App\Http\Controllers\Controller;
use App\Models\Coupon;
use App\Models\Order;
use App\Models\Product;
use App\Models\StoreCategory;
use App\Services\Audit\AuditLogger;
use App\Store\Coupons;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/** The store's coupons with their uses and the discount they gave; a used coupon is switched off, never deleted. */
class CouponController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function index(Coupons $coupons): View
    {
        $list = Coupon::query()->latest('id')->paginate(30);

        return view('admin.store.coupons.index', [
            'coupons' => $list,
            'uses' => $list->getCollection()->mapWithKeys(fn (Coupon $coupon) => [$coupon->id => $coupons->uses($coupon)]),
            'discounts' => Order::query()->whereIn('coupon_id', $list->pluck('id'))->where('status', '!=', Order::CANCELLED)->selectRaw('coupon_id, SUM(discount_amount) as total')->groupBy('coupon_id')->pluck('total', 'coupon_id'),
        ]);
    }

    public function create(): View
    {
        return view('admin.store.coupons.form', $this->formData(new Coupon(['type' => 'percent', 'is_active' => true, 'max_uses_per_customer' => 1])));
    }

    public function store(Request $request): RedirectResponse
    {
        $coupon = new Coupon(['created_by' => $request->user()->id]);
        $this->save($request, $coupon);
        $this->audit->record('store.coupon_created', $coupon, ['code' => $coupon->code]);

        return redirect()->route('admin.store.coupons.index')->with('status', 'saved');
    }

    public function edit(Coupon $coupon): View
    {
        return view('admin.store.coupons.form', $this->formData($coupon));
    }

    public function update(Request $request, Coupon $coupon): RedirectResponse
    {
        $this->save($request, $coupon);
        $this->audit->record('store.coupon_updated', $coupon, ['code' => $coupon->code]);

        return redirect()->route('admin.store.coupons.index')->with('status', 'saved');
    }

    public function destroy(Coupon $coupon): RedirectResponse
    {
        if ($coupon->orders()->exists()) {
            $coupon->update(['is_active' => false]);

            return redirect()->route('admin.store.coupons.index')->with('status', 'deactivated');
        }
        $this->audit->record('store.coupon_deleted', $coupon, ['code' => $coupon->code]);
        $coupon->delete();

        return redirect()->route('admin.store.coupons.index')->with('status', 'deleted');
    }

    private function save(Request $request, Coupon $coupon): void
    {
        $request->merge(['code' => Coupon::normalize($request->input('code'))]);
        $data = $request->validate([
            'code' => ['required', 'string', 'min:3', 'max:40', 'regex:/^[A-Z0-9_-]+$/u', Rule::unique('coupons', 'code')->ignore($coupon->id)],
            'description' => ['nullable', 'string', 'max:255'],
            'type' => ['required', Rule::in(Coupon::TYPES)],
            'value' => ['required_unless:type,free_shipping', 'nullable', 'numeric', 'min:0', 'max:1000000', ...($request->input('type') === 'percent' ? ['max:100'] : [])],
            'min_subtotal' => ['nullable', 'numeric', 'min:0', 'max:10000000'],
            'max_discount' => ['nullable', 'numeric', 'min:0', 'max:10000000'],
            'product_ids' => ['nullable', 'array'],
            'product_ids.*' => ['integer', Rule::exists('products', 'id')],
            'category_ids' => ['nullable', 'array'],
            'category_ids.*' => ['integer', Rule::exists('store_categories', 'id')],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'max_uses' => ['nullable', 'integer', 'min:1'],
            'max_uses_per_customer' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'is_active' => ['boolean'],
        ]);
        $tz = config('saas.business_timezone');
        $coupon->fill([
            ...$data,
            'value' => (float) ($data['value'] ?? 0),
            'product_ids' => array_values(array_map('intval', $data['product_ids'] ?? [])) ?: null,
            'category_ids' => array_values(array_map('intval', $data['category_ids'] ?? [])) ?: null,
            'starts_at' => filled($data['starts_at'] ?? null) ? Carbon::parse($data['starts_at'], $tz)->utc() : null,
            'ends_at' => filled($data['ends_at'] ?? null) ? Carbon::parse($data['ends_at'], $tz)->utc() : null,
            'is_active' => $request->boolean('is_active'),
        ])->save();
    }

    /** @return array<string, mixed> */
    private function formData(Coupon $coupon): array
    {
        return [
            'coupon' => $coupon,
            'products' => Product::query()->whereIn('status', ['active', 'draft'])->orderBy('id')->limit(500)->get(['id', 'name', 'sku']),
            'categories' => StoreCategory::query()->ordered()->get(),
        ];
    }
}
