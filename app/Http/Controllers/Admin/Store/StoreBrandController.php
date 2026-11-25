<?php

namespace App\Http\Controllers\Admin\Store;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\StoreBrand;
use App\Services\Audit\AuditLogger;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Brands products can belong to, with a logo. */
class StoreBrandController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function index(): View
    {
        return view('admin.store.brands.index', ['brands' => StoreBrand::query()->withCount('products')->orderBy('sort_order')->orderBy('id')->get()]);
    }

    public function create(): View
    {
        return view('admin.store.brands.form', ['brand' => new StoreBrand(['is_active' => true])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $brand = new StoreBrand;
        $this->save($request, $brand);
        $this->audit->record('store.brand_created', $brand, ['slug' => $brand->slug]);

        return redirect()->route('admin.store.brands.index')->with('status', 'saved');
    }

    public function edit(StoreBrand $brand): View
    {
        return view('admin.store.brands.form', ['brand' => $brand]);
    }

    public function update(Request $request, StoreBrand $brand): RedirectResponse
    {
        $this->save($request, $brand);
        $this->audit->record('store.brand_updated', $brand, ['slug' => $brand->slug]);

        return redirect()->route('admin.store.brands.index')->with('status', 'saved');
    }

    public function destroy(StoreBrand $brand): RedirectResponse
    {
        if ($brand->logo_path) {
            Storage::disk(Product::DISK)->delete($brand->logo_path);
        }
        $this->audit->record('store.brand_deleted', $brand, ['slug' => $brand->slug]);
        $brand->delete();

        return redirect()->route('admin.store.brands.index')->with('status', 'deleted');
    }

    private function save(Request $request, StoreBrand $brand): void
    {
        $request->merge(['slug' => Str::slug((string) ($request->input('slug') ?: $request->input('name.en') ?: Str::random(8)))]);
        $data = $request->validate([
            ...StoreBrand::localizedRules('name', max: 80),
            'slug' => ['required', 'string', 'max:120', 'regex:/^[a-z0-9-]+$/', Rule::unique('store_brands', 'slug')->ignore($brand->id)],
            'is_active' => ['boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:10000'],
            'logo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ]);
        $brand->fill(['name' => $data['name'], 'slug' => $data['slug'], 'is_active' => $request->boolean('is_active'), 'sort_order' => (int) ($data['sort_order'] ?? 0)]);
        if ($request->hasFile('logo')) {
            if ($brand->logo_path) {
                Storage::disk(Product::DISK)->delete($brand->logo_path);
            }
            $brand->logo_path = Storage::disk(Product::DISK)->putFileAs('store-brands', $request->file('logo'), Str::lower(Str::random(24)).'.'.$request->file('logo')->extension());
        }
        $brand->save();
    }
}
