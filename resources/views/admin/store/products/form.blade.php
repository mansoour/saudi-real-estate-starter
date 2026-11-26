@php
    $store = app(\App\Store\Store::class);
    $tz = config('saas.business_timezone');
    $field = 'mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm';
    $digital = old('type', $product->type) === \App\Models\Product::DIGITAL;
    $tabs = ['details' => ['label' => __('store.admin.products.tabs.details'), 'icon' => 'file-text']];
    if ($product->exists) {
        $tabs['images'] = ['label' => __('store.admin.products.tabs.images'), 'icon' => 'image', 'badge' => (string) $product->images->count()];
        $tabs['variants'] = ['label' => __('store.admin.products.tabs.variants'), 'icon' => 'layers', 'badge' => $product->variants->isNotEmpty() ? (string) $product->variants->count() : null];
        if ($product->isDigital()) {
            $tabs['delivery'] = ['label' => __('store.admin.products.tabs.delivery'), 'icon' => 'send'];
        } elseif ($product->track_stock) {
            $tabs['stock'] = ['label' => __('store.admin.products.tabs.stock'), 'icon' => 'warehouse'];
        }
    }
    $locales = app(\App\Localization\LocaleRegistry::class)->active();
@endphp
<x-layouts.admin :title="$product->exists ? $product->localized('name') : __('store.admin.products.create_'.$product->type)">
    <x-admin.section-tabs section="catalog" />
    <div class="flex flex-wrap items-center justify-between gap-3">
        <a href="{{ route('admin.store.products.index') }}" class="text-sm text-gray-600 underline">{{ __('admin.common.back') }}</a>
        @if ($product->exists)
            <div class="flex flex-wrap items-center gap-3 text-sm">
                @if ($product->isVisible())<a href="{{ $product->url() }}" target="_blank" class="font-medium text-brand-700 underline">{{ __('store.admin.products.view_in_shop') }}</a>@endif
                <form method="POST" action="{{ route('admin.store.products.duplicate', $product) }}">@csrf<button type="submit" class="font-medium text-brand-700 underline">{{ __('store.admin.products.duplicate') }}</button></form>
            </div>
        @endif
    </div>
    @if (session('status'))<p role="status" class="mt-4 rounded-md bg-green-50 px-3 py-2 text-sm text-green-800">{{ __('store.admin.products.status.'.session('status'), session('status_params', [])) }}</p>@endif
    @foreach (['options', 'variants'] as $errorKey)
        @error($errorKey)<p role="alert" class="mt-4 rounded-md bg-red-50 px-3 py-2 text-sm text-red-800">{{ $message }}</p>@enderror
    @endforeach

    <x-admin.tabs id="product" :label="__('store.admin.products.sections')" :tabs="$tabs">
        <x-admin.tab-panel name="details">
            <form method="POST" action="{{ $product->exists ? route('admin.store.products.update', $product) : route('admin.store.products.store') }}" class="grid gap-6 lg:grid-cols-3" data-test="product-form">
                @csrf
                @if ($product->exists) @method('PUT') @endif
                <input type="hidden" name="type" value="{{ old('type', $product->type) }}">
                <div class="space-y-6 lg:col-span-2">
                    <section class="space-y-4 rounded-2xl border border-gray-200 bg-white p-5">
                        <x-admin.localized-field name="name" :label="__('store.admin.products.fields.name')" :value="$product->name ?? []" required />
                        <x-admin.localized-field name="summary" :label="__('store.admin.products.fields.summary')" :value="$product->summary ?? []" textarea :rows="2" />
                        <x-admin.localized-field name="description" :label="__('store.admin.products.fields.description')" :value="$product->description ?? []" textarea :rows="8" :hint="__('store.admin.products.hints.description')" />
                    </section>

                    <section class="space-y-4 rounded-2xl border border-gray-200 bg-white p-5">
                        <h2 class="font-semibold">{{ __('store.admin.products.sections_price') }}</h2>
                        <div class="grid gap-4 sm:grid-cols-3">
                            <div><x-input-label for="price" :value="__('store.admin.products.fields.price')" /><x-text-input id="price" name="price" type="number" step="0.01" min="0" :value="old('price', $product->price)" required class="mt-1 block w-full" /><x-input-error :messages="$errors->get('price')" class="mt-1" /></div>
                            <div><x-input-label for="compare_at_price" :value="__('store.admin.products.fields.compare_at_price')" /><x-text-input id="compare_at_price" name="compare_at_price" type="number" step="0.01" min="0" :value="old('compare_at_price', $product->compare_at_price)" class="mt-1 block w-full" /><p class="mt-1 text-xs text-gray-500">{{ __('store.admin.products.hints.compare_at_price') }}</p></div>
                            <div><x-input-label for="cost_price" :value="__('store.admin.products.fields.cost_price')" /><x-text-input id="cost_price" name="cost_price" type="number" step="0.01" min="0" :value="old('cost_price', $product->cost_price)" class="mt-1 block w-full" /><p class="mt-1 text-xs text-gray-500">{{ __('store.admin.products.hints.cost_price') }}</p></div>
                        </div>
                        <label class="flex items-center gap-2 text-sm"><input type="hidden" name="is_taxable" value="0"><input type="checkbox" name="is_taxable" value="1" @checked(old('is_taxable', $product->is_taxable ?? true)) class="rounded border-gray-300"> {{ __('store.admin.products.fields.is_taxable', ['percent' => $store->taxPercent()]) }}</label>
                    </section>

                    @if ($digital)
                        <section class="space-y-4 rounded-2xl border border-gray-200 bg-white p-5" x-data="{ mode: @js(old('delivery_mode', $product->delivery_mode ?? 'download')) }">
                            <h2 class="font-semibold">{{ __('store.admin.products.sections_delivery') }}</h2>
                            <fieldset class="grid gap-2 sm:grid-cols-2">
                                <legend class="sr-only">{{ __('store.admin.products.fields.delivery_mode') }}</legend>
                                @foreach (\App\Models\Product::DELIVERY_MODES as $mode)
                                    <label class="flex cursor-pointer items-start gap-2 rounded-xl border p-3 text-sm" :class="mode === @js($mode) ? 'border-brand-600 bg-brand-50' : 'border-gray-200'">
                                        <input type="radio" name="delivery_mode" value="{{ $mode }}" x-model="mode" class="mt-0.5">
                                        <span><span class="block font-medium">{{ __('store.delivery_modes.'.$mode) }}</span><span class="block text-xs text-gray-600">{{ __('store.admin.products.delivery_hints.'.$mode) }}</span></span>
                                    </label>
                                @endforeach
                            </fieldset>
                            <div x-show="mode === 'text'" x-cloak>
                                <x-admin.localized-field name="delivery_text" :label="__('store.admin.products.fields.delivery_text')" :value="$product->delivery_text ?? []" textarea :rows="4" :hint="__('store.admin.products.hints.delivery_text')" />
                            </div>
                            <div x-show="mode === 'download'" x-cloak class="grid gap-4 sm:grid-cols-2">
                                <div><x-input-label for="download_limit" :value="__('store.admin.products.fields.download_limit')" /><x-text-input id="download_limit" name="download_limit" type="number" min="0" :value="old('download_limit', $product->download_limit)" class="mt-1 block w-full" :placeholder="(string) $store->get('download_limit')" /></div>
                                <div><x-input-label for="download_days" :value="__('store.admin.products.fields.download_days')" /><x-text-input id="download_days" name="download_days" type="number" min="0" :value="old('download_days', $product->download_days)" class="mt-1 block w-full" :placeholder="(string) $store->get('download_days')" /></div>
                                <p class="text-xs text-gray-500 sm:col-span-2">{{ __('store.admin.products.hints.downloads') }}</p>
                            </div>
                            @unless ($product->exists)<p class="text-xs text-gray-500">{{ __('store.admin.products.hints.save_first') }}</p>@endunless
                        </section>
                    @else
                        <section class="space-y-4 rounded-2xl border border-gray-200 bg-white p-5">
                            <h2 class="font-semibold">{{ __('store.admin.products.sections_stock') }}</h2>
                            <label class="flex items-center gap-2 text-sm"><input type="hidden" name="track_stock" value="0"><input type="checkbox" name="track_stock" value="1" @checked(old('track_stock', $product->track_stock)) class="rounded border-gray-300"> {{ __('store.admin.products.fields.track_stock') }}</label>
                            <div class="grid gap-4 sm:grid-cols-3">
                                @unless ($product->exists)
                                    <div><x-input-label for="stock" :value="__('store.admin.products.fields.stock')" /><x-text-input id="stock" name="stock" type="number" :value="old('stock', 0)" class="mt-1 block w-full" /></div>
                                @endunless
                                <div><x-input-label for="low_stock_threshold" :value="__('store.admin.products.fields.low_stock_threshold')" /><x-text-input id="low_stock_threshold" name="low_stock_threshold" type="number" min="0" :value="old('low_stock_threshold', $product->low_stock_threshold)" class="mt-1 block w-full" :placeholder="(string) $store->get('low_stock')" /></div>
                                <div><x-input-label for="weight_grams" :value="__('store.admin.products.fields.weight_grams')" /><x-text-input id="weight_grams" name="weight_grams" type="number" min="0" :value="old('weight_grams', $product->weight_grams)" class="mt-1 block w-full" /></div>
                            </div>
                            <label class="flex items-center gap-2 text-sm"><input type="hidden" name="allow_backorder" value="0"><input type="checkbox" name="allow_backorder" value="1" @checked(old('allow_backorder', $product->allow_backorder)) class="rounded border-gray-300"> {{ __('store.admin.products.fields.allow_backorder') }}</label>
                            @if ($product->exists)<p class="text-xs text-gray-500">{{ __('store.admin.products.hints.stock_tab') }}</p>@endif
                        </section>
                    @endif

                    <section class="space-y-4 rounded-2xl border border-gray-200 bg-white p-5">
                        <h2 class="font-semibold">{{ __('store.admin.products.sections_search') }}</h2>
                        <div><x-input-label for="slug" :value="__('store.admin.products.fields.slug')" /><x-text-input id="slug" name="slug" :value="old('slug', $product->slug)" maxlength="160" dir="ltr" class="mt-1 block w-full" /><p class="mt-1 text-xs text-gray-500">{{ __('store.admin.products.hints.slug') }}</p><x-input-error :messages="$errors->get('slug')" class="mt-1" /></div>
                        <x-admin.localized-field name="seo_title" :label="__('store.admin.products.fields.seo_title')" :value="$product->seo_title ?? []" />
                        <x-admin.localized-field name="seo_description" :label="__('store.admin.products.fields.seo_description')" :value="$product->seo_description ?? []" textarea :rows="2" />
                    </section>
                </div>

                <div class="space-y-6">
                    <section class="space-y-4 rounded-2xl border border-gray-200 bg-white p-5">
                        <div>
                            <x-input-label for="status" :value="__('store.admin.products.fields.status')" />
                            <select id="status" name="status" class="{{ $field }}">
                                @foreach (\App\Models\Product::STATUSES as $status)
                                    <option value="{{ $status }}" @selected(old('status', $product->status) === $status)>{{ __('store.product_statuses.'.$status) }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div><x-input-label for="published_at" :value="__('store.admin.products.fields.published_at')" /><x-text-input id="published_at" name="published_at" type="datetime-local" :value="old('published_at', $product->published_at?->timezone($tz)->format('Y-m-d\TH:i'))" class="mt-1 block w-full" /><p class="mt-1 text-xs text-gray-500">{{ __('store.admin.products.hints.published_at') }}</p></div>
                        <label class="flex items-center gap-2 text-sm"><input type="hidden" name="is_featured" value="0"><input type="checkbox" name="is_featured" value="1" @checked(old('is_featured', $product->is_featured)) class="rounded border-gray-300"> {{ __('store.admin.products.fields.is_featured') }}</label>
                    </section>
                    <section class="space-y-4 rounded-2xl border border-gray-200 bg-white p-5">
                        <div>
                            <x-input-label for="category_id" :value="__('store.admin.products.fields.category')" />
                            <select id="category_id" name="category_id" class="{{ $field }}">
                                <option value="">{{ __('store.admin.products.none') }}</option>
                                @foreach ($categories as $category)
                                    <option value="{{ $category->id }}" @selected((int) old('category_id', $product->category_id) === $category->id)>{{ $category->parent ? $category->parent->localized('name').' / ' : '' }}{{ $category->localized('name') }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <x-input-label for="brand_id" :value="__('store.admin.products.fields.brand')" />
                            <select id="brand_id" name="brand_id" class="{{ $field }}">
                                <option value="">{{ __('store.admin.products.none') }}</option>
                                @foreach ($brands as $brand)
                                    <option value="{{ $brand->id }}" @selected((int) old('brand_id', $product->brand_id) === $brand->id)>{{ $brand->localized('name') }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div><x-input-label for="sku" :value="__('store.admin.products.fields.sku')" /><x-text-input id="sku" name="sku" :value="old('sku', $product->sku)" maxlength="64" dir="ltr" class="mt-1 block w-full" /><x-input-error :messages="$errors->get('sku')" class="mt-1" /></div>
                        <div><x-input-label for="max_per_order" :value="__('store.admin.products.fields.max_per_order')" /><x-text-input id="max_per_order" name="max_per_order" type="number" min="1" :value="old('max_per_order', $product->max_per_order)" class="mt-1 block w-full" /></div>
                        <div><x-input-label for="sort_order" :value="__('store.admin.products.fields.sort_order')" /><x-text-input id="sort_order" name="sort_order" type="number" min="0" :value="old('sort_order', $product->sort_order ?? 0)" class="mt-1 block w-full" /></div>
                    </section>
                    <x-primary-button class="w-full justify-center">{{ __('ui.actions.save') }}</x-primary-button>
                </div>
            </form>
            @if ($product->exists)
                <form method="POST" action="{{ route('admin.store.products.destroy', $product) }}" class="mt-4" onsubmit="return confirm(@js(__('store.admin.products.delete_confirm')))">
                    @csrf @method('DELETE')
                    <button type="submit" class="text-sm font-medium text-red-700 underline">{{ __('store.admin.products.delete') }}</button>
                </form>
            @endif
        </x-admin.tab-panel>

        @if ($product->exists)
            <x-admin.tab-panel name="images">
                <section class="space-y-4 rounded-2xl border border-gray-200 bg-white p-5" data-test="product-images">
                    <p class="text-sm text-gray-600">{{ __('store.admin.products.images_intro') }}</p>
                    @if ($product->images->isNotEmpty())
                        <form method="POST" action="{{ route('admin.store.products.images.sort', $product) }}" class="space-y-3">
                            @csrf @method('PATCH')
                            <ul class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                                @foreach ($product->images as $image)
                                    <li class="space-y-1 rounded-xl border border-gray-200 p-2">
                                        <img src="{{ $image->url(480) }}" alt="" class="aspect-square w-full rounded-lg object-cover">
                                        <input type="hidden" name="order[]" value="{{ $image->id }}">
                                        <p class="text-xs text-gray-500">{{ $loop->first ? __('store.admin.products.cover') : __('store.admin.products.picture', ['number' => $loop->iteration]) }}</p>
                                        <div class="flex gap-2 text-xs">
                                            @unless ($loop->first)<button type="submit" form="move-{{ $image->id }}" class="text-brand-700 underline">{{ __('store.admin.products.make_cover') }}</button>@endunless
                                            <button type="submit" form="delete-image-{{ $image->id }}" class="text-red-700 underline">{{ __('store.admin.products.remove') }}</button>
                                        </div>
                                    </li>
                                @endforeach
                            </ul>
                        </form>
                        @foreach ($product->images as $image)
                            <form id="move-{{ $image->id }}" method="POST" action="{{ route('admin.store.products.images.sort', $product) }}" class="hidden">
                                @csrf @method('PATCH')
                                <input type="hidden" name="order[]" value="{{ $image->id }}">
                                @foreach ($product->images->where('id', '!=', $image->id) as $other)<input type="hidden" name="order[]" value="{{ $other->id }}">@endforeach
                            </form>
                            <form id="delete-image-{{ $image->id }}" method="POST" action="{{ route('admin.store.products.images.destroy', [$product, $image]) }}" class="hidden">@csrf @method('DELETE')</form>
                        @endforeach
                    @endif
                    <form method="POST" action="{{ route('admin.store.products.images.store', $product) }}" enctype="multipart/form-data" class="flex flex-wrap items-end gap-3 border-t border-gray-100 pt-4">
                        @csrf
                        <div><x-input-label for="images" :value="__('store.admin.products.add_pictures')" /><input id="images" name="images[]" type="file" multiple accept="image/jpeg,image/png,image/webp" required class="mt-1 block text-sm"><x-input-error :messages="$errors->get('images.*')" class="mt-1" /></div>
                        <x-primary-button>{{ __('store.admin.products.upload') }}</x-primary-button>
                    </form>
                </section>
            </x-admin.tab-panel>

            <x-admin.tab-panel name="variants">
                <section class="space-y-4 rounded-2xl border border-gray-200 bg-white p-5" data-test="product-options">
                    <h2 class="font-semibold">{{ __('store.admin.products.options_title') }}</h2>
                    <p class="text-sm text-gray-600">{{ __('store.admin.products.options_intro') }}</p>
                    <form method="POST" action="{{ route('admin.store.products.options', $product) }}" class="space-y-4">
                        @csrf @method('PUT')
                        @foreach (range(0, \App\Http\Controllers\Admin\Store\ProductPartsController::MAX_OPTIONS - 1) as $index)
                            @php($option = $product->options[$index] ?? null)
                            <fieldset class="rounded-xl border border-gray-200 p-4">
                                <legend class="px-1 text-sm font-medium">{{ __('store.admin.products.option_number', ['number' => $index + 1]) }}</legend>
                                <div class="grid gap-4 sm:grid-cols-2">
                                    @foreach ($locales as $code => $locale)
                                        <div>
                                            <label class="block text-xs text-gray-500" for="option-{{ $index }}-name-{{ $code }}">{{ __('store.admin.products.option_name') }} · {{ $locale['native_name'] }}</label>
                                            <input id="option-{{ $index }}-name-{{ $code }}" name="options[{{ $index }}][name][{{ $code }}]" value="{{ $option?->name[$code] ?? '' }}" maxlength="40" dir="{{ $locale['direction'] }}" class="{{ $field }}" placeholder="{{ $index === 0 ? __('store.admin.products.option_example_name') : '' }}">
                                            <label class="mt-2 block text-xs text-gray-500" for="option-{{ $index }}-values-{{ $code }}">{{ __('store.admin.products.option_values') }} · {{ $locale['native_name'] }}</label>
                                            <textarea id="option-{{ $index }}-values-{{ $code }}" name="options[{{ $index }}][values][{{ $code }}]" rows="3" dir="{{ $locale['direction'] }}" class="{{ $field }}" placeholder="{{ $index === 0 ? __('store.admin.products.option_example_values') : '' }}">{{ $option ? $option->values->map(fn ($value) => $value->value[$code] ?? '')->implode("\n") : '' }}</textarea>
                                        </div>
                                    @endforeach
                                </div>
                            </fieldset>
                        @endforeach
                        <x-primary-button>{{ __('store.admin.products.save_options') }}</x-primary-button>
                    </form>
                </section>

                @if ($product->variants->isNotEmpty())
                    <section class="mt-6 overflow-x-auto rounded-2xl border border-gray-200 bg-white p-5" data-test="product-variants">
                        <h2 class="font-semibold">{{ __('store.admin.products.variants_title') }}</h2>
                        <p class="text-sm text-gray-600">{{ __('store.admin.products.variants_intro', ['price' => $store->money($product->price)]) }}</p>
                        <form method="POST" action="{{ route('admin.store.products.variants', $product) }}" class="mt-4">
                            @csrf @method('PUT')
                            <table class="min-w-full text-sm">
                                <thead class="text-xs uppercase text-gray-500"><tr>
                                    @foreach (['variant', 'sku', 'price', 'compare', 'stock', 'weight', 'picture', 'sold'] as $column)
                                        <th class="px-2 py-1 text-start font-semibold">{{ __('store.admin.products.variant_columns.'.$column) }}</th>
                                    @endforeach
                                </tr></thead>
                                <tbody class="divide-y divide-gray-100">
                                    @foreach ($product->variants as $variant)
                                        <tr>
                                            <td class="px-2 py-2 font-medium">{{ $variant->name() }}</td>
                                            <td class="px-2 py-2"><input name="variants[{{ $variant->id }}][sku]" value="{{ $variant->sku }}" maxlength="64" dir="ltr" class="w-28 rounded-md border-gray-300 text-sm" aria-label="{{ __('store.admin.products.variant_columns.sku') }}"></td>
                                            <td class="px-2 py-2"><input name="variants[{{ $variant->id }}][price]" value="{{ $variant->price }}" type="number" step="0.01" min="0" class="w-24 rounded-md border-gray-300 text-sm" aria-label="{{ __('store.admin.products.variant_columns.price') }}"></td>
                                            <td class="px-2 py-2"><input name="variants[{{ $variant->id }}][compare_at_price]" value="{{ $variant->compare_at_price }}" type="number" step="0.01" min="0" class="w-24 rounded-md border-gray-300 text-sm" aria-label="{{ __('store.admin.products.variant_columns.compare') }}"></td>
                                            <td class="px-2 py-2"><input name="variants[{{ $variant->id }}][stock]" value="{{ $variant->stock }}" type="number" class="w-20 rounded-md border-gray-300 text-sm" aria-label="{{ __('store.admin.products.variant_columns.stock') }}"></td>
                                            <td class="px-2 py-2"><input name="variants[{{ $variant->id }}][weight_grams]" value="{{ $variant->weight_grams }}" type="number" min="0" class="w-20 rounded-md border-gray-300 text-sm" aria-label="{{ __('store.admin.products.variant_columns.weight') }}"></td>
                                            <td class="px-2 py-2">
                                                <select name="variants[{{ $variant->id }}][product_image_id]" class="rounded-md border-gray-300 text-sm" aria-label="{{ __('store.admin.products.variant_columns.picture') }}">
                                                    <option value="">—</option>
                                                    @foreach ($product->images as $image)<option value="{{ $image->id }}" @selected($variant->product_image_id === $image->id)>{{ __('store.admin.products.picture', ['number' => $loop->iteration]) }}</option>@endforeach
                                                </select>
                                            </td>
                                            <td class="px-2 py-2"><input type="hidden" name="variants[{{ $variant->id }}][is_active]" value="0"><input type="checkbox" name="variants[{{ $variant->id }}][is_active]" value="1" @checked($variant->is_active) class="rounded border-gray-300" aria-label="{{ __('store.admin.products.variant_columns.sold') }}"></td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                            <x-primary-button class="mt-4">{{ __('ui.actions.save') }}</x-primary-button>
                        </form>
                    </section>
                @endif
            </x-admin.tab-panel>

            @if ($product->isDigital())
                <x-admin.tab-panel name="delivery">
                    @if ($product->delivery_mode === 'download')
                        <section class="space-y-4 rounded-2xl border border-gray-200 bg-white p-5" data-test="product-files">
                            <h2 class="font-semibold">{{ __('store.admin.products.files_title') }}</h2>
                            <p class="text-sm text-gray-600">{{ __('store.admin.products.files_intro') }}</p>
                            <ul class="divide-y divide-gray-100 text-sm">
                                @forelse ($product->files as $file)
                                    <li class="flex flex-wrap items-center justify-between gap-3 py-2">
                                        <span><a href="{{ route('admin.store.products.files.show', [$product, $file]) }}" class="font-medium text-brand-700 underline">{{ $file->name }}</a> <span class="text-xs text-gray-500">{{ \Illuminate\Support\Number::fileSize($file->size) }}</span></span>
                                        <form method="POST" action="{{ route('admin.store.products.files.destroy', [$product, $file]) }}" onsubmit="return confirm(@js(__('store.admin.products.file_delete_confirm')))">@csrf @method('DELETE')<button type="submit" class="text-xs text-red-700 underline">{{ __('store.admin.products.remove') }}</button></form>
                                    </li>
                                @empty
                                    <li class="py-2 text-amber-800">{{ __('store.admin.products.no_files') }}</li>
                                @endforelse
                            </ul>
                            <form method="POST" action="{{ route('admin.store.products.files.store', $product) }}" enctype="multipart/form-data" class="flex flex-wrap items-end gap-3 border-t border-gray-100 pt-4">
                                @csrf
                                <div><x-input-label for="file" :value="__('store.admin.products.add_file')" /><input id="file" name="file" type="file" required class="mt-1 block text-sm"><x-input-error :messages="$errors->get('file')" class="mt-1" /></div>
                                <div><x-input-label for="file_name" :value="__('store.admin.products.file_name')" /><x-text-input id="file_name" name="name" maxlength="160" class="mt-1 block w-56" /></div>
                                @if ($product->variants->isNotEmpty())
                                    <div><x-input-label for="file_variant" :value="__('store.admin.products.for_variant')" /><select id="file_variant" name="variant_id" class="mt-1 rounded-md border-gray-300 text-sm"><option value="">{{ __('store.admin.products.all_variants') }}</option>@foreach ($product->variants as $variant)<option value="{{ $variant->id }}">{{ $variant->name() }}</option>@endforeach</select></div>
                                @endif
                                <x-primary-button>{{ __('store.admin.products.upload') }}</x-primary-button>
                            </form>
                        </section>
                    @elseif ($product->delivery_mode === 'keys')
                        <section class="space-y-4 rounded-2xl border border-gray-200 bg-white p-5" data-test="product-keys">
                            <h2 class="font-semibold">{{ __('store.admin.products.keys_title') }}</h2>
                            <p class="text-sm text-gray-600">{{ __('store.admin.products.keys_intro', ['left' => $keysLeft, 'used' => $keysUsed]) }}</p>
                            <form method="POST" action="{{ route('admin.store.products.keys.store', $product) }}" class="space-y-3">
                                @csrf
                                <label for="codes" class="text-sm font-medium text-gray-700">{{ __('store.admin.products.keys_add') }}</label>
                                <textarea id="codes" name="codes" rows="5" required dir="ltr" class="{{ $field }} font-mono"></textarea>
                                @if ($product->variants->isNotEmpty())
                                    <select name="variant_id" class="rounded-md border-gray-300 text-sm" aria-label="{{ __('store.admin.products.for_variant') }}"><option value="">{{ __('store.admin.products.all_variants') }}</option>@foreach ($product->variants as $variant)<option value="{{ $variant->id }}">{{ $variant->name() }}</option>@endforeach</select>
                                @endif
                                <x-primary-button>{{ __('store.admin.products.keys_import') }}</x-primary-button>
                            </form>
                            <ul class="divide-y divide-gray-100 text-sm">
                                @foreach ($keys as $licenseKey)
                                    <li class="flex flex-wrap items-center justify-between gap-3 py-2">
                                        <span class="font-mono" dir="ltr">{{ $licenseKey->masked() }}</span>
                                        @if ($licenseKey->orderItem)
                                            <a href="{{ route('admin.store.orders.show', $licenseKey->orderItem->order) }}" class="text-xs text-brand-700 underline">{{ $licenseKey->orderItem->order->label() }}</a>
                                        @else
                                            <form method="POST" action="{{ route('admin.store.products.keys.destroy', [$product, $licenseKey]) }}">@csrf @method('DELETE')<button type="submit" class="text-xs text-red-700 underline">{{ __('store.admin.products.remove') }}</button></form>
                                        @endif
                                    </li>
                                @endforeach
                            </ul>
                        </section>
                    @else
                        <p class="rounded-2xl border border-gray-200 bg-white p-5 text-sm text-gray-600">{{ __('store.admin.products.delivery_hints.'.$product->delivery_mode) }}</p>
                    @endif
                </x-admin.tab-panel>
            @elseif ($product->track_stock)
                <x-admin.tab-panel name="stock">
                    <section class="space-y-4 rounded-2xl border border-gray-200 bg-white p-5" data-test="product-stock">
                        <p class="text-sm text-gray-600">{{ $product->variants->isNotEmpty() ? __('store.admin.products.stock_by_variant') : __('store.admin.products.stock_now', ['count' => $product->stock]) }}</p>
                        <form method="POST" action="{{ route('admin.store.products.stock', $product) }}" class="flex flex-wrap items-end gap-3">
                            @csrf
                            @if ($product->variants->isNotEmpty())
                                <div><x-input-label for="stock_variant" :value="__('store.admin.products.for_variant')" /><select id="stock_variant" name="variant_id" required class="mt-1 rounded-md border-gray-300 text-sm">@foreach ($product->variants as $variant)<option value="{{ $variant->id }}">{{ $variant->name() }} ({{ $variant->stock }})</option>@endforeach</select></div>
                            @endif
                            <div><x-input-label for="stock_mode" :value="__('store.admin.products.stock_mode')" /><select id="stock_mode" name="mode" class="mt-1 rounded-md border-gray-300 text-sm"><option value="add">{{ __('store.admin.products.stock_add') }}</option><option value="set">{{ __('store.admin.products.stock_set') }}</option></select></div>
                            <div><x-input-label for="stock_quantity" :value="__('store.admin.products.stock_quantity')" /><x-text-input id="stock_quantity" name="quantity" type="number" required class="mt-1 block w-28" /></div>
                            <div><x-input-label for="stock_note" :value="__('store.admin.products.stock_note')" /><x-text-input id="stock_note" name="note" maxlength="255" class="mt-1 block w-56" /></div>
                            <x-primary-button>{{ __('ui.actions.save') }}</x-primary-button>
                        </form>
                        @if ($movements->isNotEmpty())
                            <ul class="divide-y divide-gray-100 border-t border-gray-100 text-sm">
                                @foreach ($movements as $movement)
                                    <li class="flex justify-between py-2"><span>{{ __('store.stock_reasons.'.$movement->reason) }}@if ($movement->variant) · {{ $movement->variant->name() }}@endif @if ($movement->order) · {{ $movement->order->label() }}@endif <span class="text-xs text-gray-500">{{ $movement->created_at->timezone($tz)->translatedFormat('j M, H:i') }}</span></span><span class="tabular-nums" dir="ltr">{{ $movement->change > 0 ? '+' : '' }}{{ $movement->change }} → {{ $movement->stock_after }}</span></li>
                                @endforeach
                            </ul>
                        @endif
                    </section>
                </x-admin.tab-panel>
            @endif
        @endif
    </x-admin.tabs>
</x-layouts.admin>
