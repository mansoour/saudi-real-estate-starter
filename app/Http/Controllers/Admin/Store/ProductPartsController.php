<?php

namespace App\Http\Controllers\Admin\Store;

use App\Http\Controllers\Controller;
use App\Localization\LocaleRegistry;
use App\Models\LicenseKey;
use App\Models\Product;
use App\Models\ProductFile;
use App\Models\ProductImage;
use App\Models\ProductOption;
use App\Models\ProductVariant;
use App\Services\Audit\AuditLogger;
use App\Store\Inventory;
use App\Support\UploadStorage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

/**
 * The parts of a product edited on its page: pictures (upload, order, remove), options and the
 * variants made from them (each with its SKU, price, stock, weight and picture), the files a
 * digital product delivers (kept privately), its pool of license keys, and stock changes with
 * their reason.
 */
class ProductPartsController extends Controller
{
    public const MAX_OPTIONS = 3;

    public const MAX_VALUES = 20;

    public const MAX_VARIANTS = 100;

    public function __construct(private readonly AuditLogger $audit) {}

    public function uploadImages(Request $request, Product $product): RedirectResponse
    {
        $request->validate(['images' => ['required', 'array', 'max:12'], 'images.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:8192']]);
        $next = (int) $product->images()->max('sort_order');
        foreach ($request->file('images') as $file) {
            $path = Storage::disk(Product::DISK)->putFileAs('products/'.$product->id, $file, Str::lower(Str::random(24)).'.'.strtolower($file->extension() ?: 'jpg'));
            $product->images()->create(['path' => $path, 'sort_order' => ++$next]);
        }

        return $this->back($product, 'images', 'images-added');
    }

    /** New order of the pictures: the first is the cover. */
    public function sortImages(Request $request, Product $product): RedirectResponse
    {
        $ids = $request->validate(['order' => ['required', 'array'], 'order.*' => ['integer']])['order'];
        foreach (array_values($ids) as $position => $id) {
            $product->images()->whereKey($id)->update(['sort_order' => $position]);
        }

        return $this->back($product, 'images', 'saved');
    }

    public function deleteImage(Product $product, ProductImage $image): RedirectResponse
    {
        abort_unless($image->product_id === $product->id, 404);
        Storage::disk(Product::DISK)->delete($image->path);
        $image->delete();

        return $this->back($product, 'images', 'image-removed');
    }

    /**
     * Options and their values (one input per language, values on separate lines in the same
     * order), then the variants: every combination, keeping those that already exist.
     */
    public function saveOptions(Request $request, Product $product): RedirectResponse
    {
        $data = $request->validate([
            'options' => ['array', 'max:'.self::MAX_OPTIONS],
            'options.*.name' => ['array'],
            'options.*.name.*' => ['nullable', 'string', 'max:40'],
            'options.*.values' => ['array'],
            'options.*.values.*' => ['nullable', 'string', 'max:2000'],
        ]);
        $locales = array_keys(app(LocaleRegistry::class)->active());
        $options = collect($data['options'] ?? [])->map(function (array $option) use ($locales): ?array {
            $names = array_filter(array_map(fn ($name) => trim((string) $name), $option['name'] ?? []));
            $lines = collect($locales)->mapWithKeys(fn (string $locale) => [$locale => array_values(array_filter(array_map('trim', preg_split('/\R/u', (string) ($option['values'][$locale] ?? '')) ?: [])))]);
            $count = min(self::MAX_VALUES, (int) $lines->map(fn ($values) => count($values))->max());
            if ($names === [] || $count === 0) {
                return null;
            }
            $values = [];
            for ($i = 0; $i < $count; $i++) {
                $values[] = $lines->map(fn ($list) => $list[$i] ?? null)->filter()->all();
            }

            return ['name' => $names, 'values' => $values];
        })->filter()->values();

        $combinations = $options->reduce(fn (int $carry, array $option) => $carry * count($option['values']), $options->isEmpty() ? 0 : 1);
        if ($combinations > self::MAX_VARIANTS) {
            return back()->withErrors(['options' => __('store.admin.products.too_many_variants', ['count' => $combinations, 'max' => self::MAX_VARIANTS])]);
        }

        DB::transaction(function () use ($product, $options): void {
            $existing = $product->options()->with('values')->get();
            $kept = [];
            $keptOptions = [];
            foreach ($options as $position => $option) {
                /** @var ProductOption $model */
                $model = $existing[$position] ?? $product->options()->make();
                $model->fill(['name' => $option['name'], 'sort_order' => $position])->save();
                $values = $model->values()->get();
                $valueIds = [];
                foreach ($option['values'] as $index => $value) {
                    $valueModel = $values[$index] ?? $model->values()->make();
                    $valueModel->fill(['value' => $value, 'sort_order' => $index])->save();
                    $valueIds[] = $valueModel->id;
                }
                $model->values()->whereNotIn('id', $valueIds)->delete();
                $kept[] = $valueIds;
                $keptOptions[] = $model->id;
            }
            $product->options()->whereNotIn('id', $keptOptions)->delete();

            // Every combination; existing variants with the same values keep their stock and prices.
            $wanted = $kept === [] ? [] : array_map(function (array $ids): array {
                sort($ids);

                return $ids;
            }, $this->cartesian($kept));
            $variants = $product->variants()->get();
            foreach ($variants as $variant) {
                $ids = array_map('intval', $variant->option_value_ids ?? []);
                sort($ids);
                if (! in_array($ids, $wanted, true)) {
                    $variant->delete();
                }
            }
            foreach ($wanted as $index => $ids) {
                $match = $variants->first(function (ProductVariant $variant) use ($ids): bool {
                    $current = array_map('intval', $variant->option_value_ids ?? []);
                    sort($current);

                    return $current === $ids;
                });
                if ($match === null) {
                    $product->variants()->create(['option_value_ids' => $ids, 'stock' => 0, 'sort_order' => $index, 'is_active' => true]);
                } else {
                    $match->update(['sort_order' => $index]);
                }
            }
        });
        $this->audit->record('store.product_options_saved', $product, ['options' => $options->count()]);

        return $this->back($product, 'variants', 'saved');
    }

    /** Each variant's SKU, price, weight, picture, whether it is sold, and its stock (a change is counted). */
    public function saveVariants(Request $request, Product $product, Inventory $inventory): RedirectResponse
    {
        $data = $request->validate([
            'variants' => ['required', 'array'],
            'variants.*.sku' => ['nullable', 'string', 'max:64'],
            'variants.*.price' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'variants.*.compare_at_price' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'variants.*.stock' => ['nullable', 'integer', 'min:-99999', 'max:9999999'],
            'variants.*.weight_grams' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'variants.*.product_image_id' => ['nullable', 'integer'],
            'variants.*.is_active' => ['boolean'],
        ]);
        foreach ($product->variants()->get() as $variant) {
            $row = $data['variants'][$variant->id] ?? null;
            if ($row === null) {
                continue;
            }
            $sku = filled($row['sku'] ?? null) ? trim((string) $row['sku']) : null;
            if ($sku !== null && ProductVariant::query()->where('sku', $sku)->whereKeyNot($variant->id)->exists()) {
                return back()->withErrors(['variants' => __('store.admin.products.sku_taken', ['sku' => $sku])]);
            }
            $variant->update([
                'sku' => $sku,
                'price' => $row['price'] ?? null,
                'compare_at_price' => $row['compare_at_price'] ?? null,
                'weight_grams' => $row['weight_grams'] ?? null,
                'product_image_id' => $product->images()->whereKey($row['product_image_id'] ?? 0)->exists() ? (int) $row['product_image_id'] : null,
                'is_active' => (bool) ($row['is_active'] ?? false),
            ]);
            if (isset($row['stock']) && (int) $row['stock'] !== $variant->stock) {
                $inventory->adjust($product, $variant, (int) $row['stock'] - $variant->stock, 'correction', $request->user());
            }
        }

        return $this->back($product, 'variants', 'saved');
    }

    public function uploadFile(Request $request, Product $product): RedirectResponse
    {
        abort_unless($product->isDigital(), 404);
        $data = $request->validate([
            'file' => ['required', 'file', 'max:'.(200 * 1024)],
            'name' => ['nullable', 'string', 'max:160'],
            'variant_id' => ['nullable', 'integer'],
        ]);
        $file = $request->file('file');
        $path = 'product-files/'.$product->id.'/'.Str::random(32).'.'.strtolower($file->getClientOriginalExtension() ?: 'bin');
        $stream = fopen($file->getRealPath(), 'r');
        UploadStorage::disk()->writeStream($path, $stream);
        if (is_resource($stream)) {
            fclose($stream);
        }
        $product->files()->create([
            'product_variant_id' => $product->variants()->whereKey($data['variant_id'] ?? 0)->exists() ? (int) $data['variant_id'] : null,
            'name' => filled($data['name'] ?? null) ? trim($data['name']) : $file->getClientOriginalName(),
            'path' => $path,
            'size' => (int) $file->getSize(),
            'mime' => $file->getMimeType(),
            'sort_order' => (int) $product->files()->max('sort_order') + 1,
        ]);
        $this->audit->record('store.product_file_added', $product, ['name' => $file->getClientOriginalName()]);

        return $this->back($product, 'delivery', 'file-added');
    }

    public function downloadFile(Product $product, ProductFile $file, UploadStorage $storage): Response
    {
        abort_unless($file->product_id === $product->id, 404);

        return $storage->response($file->path, (string) ($file->mime ?: 'application/octet-stream'));
    }

    /** Removes a file: customers' links to it stop working (the page warns staff before). */
    public function deleteFile(Product $product, ProductFile $file): RedirectResponse
    {
        abort_unless($file->product_id === $product->id, 404);
        UploadStorage::disk()->delete($file->path);
        $file->delete();
        $this->audit->record('store.product_file_removed', $product, ['name' => $file->name]);

        return $this->back($product, 'delivery', 'file-removed');
    }

    /** Codes pasted one per line; ones already in the pool are skipped. */
    public function importKeys(Request $request, Product $product): RedirectResponse
    {
        abort_unless($product->isDigital(), 404);
        $data = $request->validate(['codes' => ['required', 'string', 'max:200000'], 'variant_id' => ['nullable', 'integer']]);
        $variant = $product->variants()->whereKey($data['variant_id'] ?? 0)->first();
        $codes = collect(preg_split('/\R/u', $data['codes']) ?: [])->map(fn ($code) => trim((string) $code))->filter(fn ($code) => $code !== '' && mb_strlen($code) <= 500)->unique();
        $added = 0;
        foreach ($codes as $code) {
            $hash = LicenseKey::hash($code);
            if (LicenseKey::query()->where('product_id', $product->id)->where('code_hash', $hash)->exists()) {
                continue;
            }
            LicenseKey::query()->create(['product_id' => $product->id, 'product_variant_id' => $variant?->id, 'code' => $code, 'code_hash' => $hash, 'created_by' => $request->user()->id]);
            $added++;
        }
        $this->audit->record('store.keys_imported', $product, ['added' => $added, 'skipped' => $codes->count() - $added]);

        return $this->back($product, 'delivery', 'keys-added', ['added' => $added, 'skipped' => $codes->count() - $added]);
    }

    public function deleteKey(Product $product, LicenseKey $key): RedirectResponse
    {
        abort_unless($key->product_id === $product->id && $key->order_item_id === null, 404);
        $key->delete();

        return $this->back($product, 'delivery', 'key-removed');
    }

    /** Stock received (added) or counted (set), for the product or one variant, with a note. */
    public function adjustStock(Request $request, Product $product, Inventory $inventory): RedirectResponse
    {
        $data = $request->validate([
            'variant_id' => ['nullable', 'integer'],
            'mode' => ['required', Rule::in(['add', 'set'])],
            'quantity' => ['required', 'integer', 'min:-99999', 'max:9999999'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);
        $variant = isset($data['variant_id']) ? $product->variants()->findOrFail($data['variant_id']) : null;
        $current = $variant ? $variant->stock : $product->stock;
        $change = $data['mode'] === 'set' ? (int) $data['quantity'] - $current : (int) $data['quantity'];
        $inventory->adjust($product, $variant, $change, $data['mode'] === 'set' ? 'correction' : 'restock', $request->user(), $data['note'] ?? null);

        return $this->back($product, 'stock', 'stock-saved');
    }

    /**
     * @param  list<list<int>>  $sets
     * @return list<list<int>>
     */
    private function cartesian(array $sets): array
    {
        $result = [[]];
        foreach ($sets as $set) {
            $next = [];
            foreach ($result as $partial) {
                foreach ($set as $value) {
                    $next[] = [...$partial, $value];
                }
            }
            $result = $next;
        }

        return $result;
    }

    /** @param  array<string, int>  $params */
    private function back(Product $product, string $tab, string $status, array $params = []): RedirectResponse
    {
        return redirect()->to(route('admin.store.products.edit', $product).'#product-'.$tab)->with('status', $status)->with('status_params', $params);
    }
}
