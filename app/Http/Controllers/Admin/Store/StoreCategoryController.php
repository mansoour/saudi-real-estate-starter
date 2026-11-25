<?php

namespace App\Http\Controllers\Admin\Store;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\StoreCategory;
use App\Services\Audit\AuditLogger;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** The shop's categories (one level of sub-categories), with a picture and their order. */
class StoreCategoryController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function index(): View
    {
        return view('admin.store.categories.index', [
            'categories' => StoreCategory::query()->whereNull('parent_id')->with(['children' => fn ($q) => $q->withCount('products')])->withCount('products')->ordered()->get(),
        ]);
    }

    public function create(): View
    {
        return view('admin.store.categories.form', ['category' => new StoreCategory(['is_active' => true]), 'parents' => $this->parents(null)]);
    }

    public function store(Request $request): RedirectResponse
    {
        $category = new StoreCategory;
        $this->save($request, $category);
        $this->audit->record('store.category_created', $category, ['slug' => $category->slug]);

        return redirect()->route('admin.store.categories.index')->with('status', 'saved');
    }

    public function edit(StoreCategory $category): View
    {
        return view('admin.store.categories.form', ['category' => $category, 'parents' => $this->parents($category)]);
    }

    public function update(Request $request, StoreCategory $category): RedirectResponse
    {
        $this->save($request, $category);
        $this->audit->record('store.category_updated', $category, ['slug' => $category->slug]);

        return redirect()->route('admin.store.categories.index')->with('status', 'saved');
    }

    /** Its products and sub-categories stay, without this category. */
    public function destroy(StoreCategory $category): RedirectResponse
    {
        Product::query()->where('category_id', $category->id)->update(['category_id' => $category->parent_id]);
        StoreCategory::query()->where('parent_id', $category->id)->update(['parent_id' => null]);
        if ($category->image_path) {
            Storage::disk(Product::DISK)->delete($category->image_path);
        }
        $this->audit->record('store.category_deleted', $category, ['slug' => $category->slug]);
        $category->delete();

        return redirect()->route('admin.store.categories.index')->with('status', 'deleted');
    }

    private function save(Request $request, StoreCategory $category): void
    {
        $request->merge(['slug' => Str::slug((string) ($request->input('slug') ?: $request->input('name.en') ?: Str::random(8)))]);
        $data = $request->validate([
            ...StoreCategory::localizedRules('name', max: 80),
            ...StoreCategory::localizedRules('description', required: false, max: 1000),
            'slug' => ['required', 'string', 'max:120', 'regex:/^[a-z0-9-]+$/', Rule::unique('store_categories', 'slug')->ignore($category->id)],
            'parent_id' => ['nullable', 'integer', Rule::exists('store_categories', 'id')->whereNull('parent_id'), Rule::notIn(array_filter([$category->id]))],
            'is_active' => ['boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:10000'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
            'remove_image' => ['boolean'],
        ]);
        $category->fill([
            'name' => $data['name'], 'description' => $data['description'] ?? null, 'slug' => $data['slug'],
            // A category with its own sub-categories stays at the top.
            'parent_id' => $category->exists && $category->children()->exists() ? null : ($data['parent_id'] ?? null),
            'is_active' => $request->boolean('is_active'), 'sort_order' => (int) ($data['sort_order'] ?? 0),
        ]);
        if ($request->boolean('remove_image') && $category->image_path) {
            Storage::disk(Product::DISK)->delete($category->image_path);
            $category->image_path = null;
        }
        if ($request->hasFile('image')) {
            $category->image_path = Storage::disk(Product::DISK)->putFileAs('store-categories', $request->file('image'), Str::lower(Str::random(24)).'.'.$request->file('image')->extension());
        }
        $category->save();
    }

    private function parents(?StoreCategory $category): mixed
    {
        return StoreCategory::query()->whereNull('parent_id')->when($category?->id, fn ($q, $id) => $q->whereKeyNot($id))->ordered()->get();
    }
}
