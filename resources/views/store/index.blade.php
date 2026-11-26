@php
    $title = $category?->localized('name') ?? $brand?->localized('name') ?? app(\App\Support\SitePages::class)->title('shop', __('store.shop.title'));
    $field = 'block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-brand-500 focus:ring-brand-500';
@endphp
<x-layouts.public :title="$title">
    <div class="mx-auto max-w-7xl px-4 py-8 sm:px-6 lg:px-8" data-test="shop">
        <x-public-page-heading :page="$category || $brand ? null : 'shop'" :title="$title" :intro="$category?->localized('description') ?? __('store.shop.intro')" icon="store" />

        @if ($category)
            <nav aria-label="{{ __('store.shop.breadcrumb') }}" class="mt-4 text-sm text-gray-600">
                <a href="{{ route('shop.index') }}" class="hover:underline">{{ __('store.shop.title') }}</a>
                @if ($category->parent) <span aria-hidden="true">/</span> <a href="{{ route('shop.category', $category->parent->slug) }}" class="hover:underline">{{ $category->parent->localized('name') }}</a>@endif
                <span aria-hidden="true">/</span> <span class="text-gray-900">{{ $category->localized('name') }}</span>
            </nav>
        @endif

        <div class="mt-6 grid gap-8 lg:grid-cols-[16rem_1fr]">
            {{-- Filters: a form that reloads the list (works without JavaScript). --}}
            <aside class="space-y-6" aria-label="{{ __('store.shop.filters') }}">
                <form method="GET" class="space-y-4" data-test="shop-filters">
                    <div>
                        <label for="shop-q" class="text-sm font-medium text-gray-700">{{ __('store.shop.search') }}</label>
                        <input id="shop-q" type="search" name="q" value="{{ $search }}" maxlength="100" class="mt-1 {{ $field }}" placeholder="{{ __('store.shop.search_placeholder') }}">
                    </div>
                    <div>
                        <label for="shop-sort" class="text-sm font-medium text-gray-700">{{ __('store.shop.sort') }}</label>
                        <select id="shop-sort" name="sort" class="mt-1 {{ $field }}" onchange="this.form.submit()">
                            @foreach (\App\Http\Controllers\Store\ShopController::SORTS as $option)
                                <option value="{{ $option }}" @selected($sort === $option)>{{ __('store.shop.sorts.'.$option) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="shop-type" class="text-sm font-medium text-gray-700">{{ __('store.shop.type') }}</label>
                        <select id="shop-type" name="type" class="mt-1 {{ $field }}">
                            <option value="">{{ __('store.shop.any_type') }}</option>
                            @foreach (\App\Models\Product::TYPES as $type)
                                <option value="{{ $type }}" @selected(($filters['type'] ?? '') === $type)>{{ __('store.types.'.$type) }}</option>
                            @endforeach
                        </select>
                    </div>
                    @if (! $brand && $brands->isNotEmpty())
                        <div>
                            <label for="shop-brand" class="text-sm font-medium text-gray-700">{{ __('store.shop.brand') }}</label>
                            <select id="shop-brand" name="brand" class="mt-1 {{ $field }}">
                                <option value="">{{ __('store.shop.any_brand') }}</option>
                                @foreach ($brands as $option)
                                    <option value="{{ $option->id }}" @selected((int) ($filters['brand'] ?? 0) === $option->id)>{{ $option->localized('name') }}</option>
                                @endforeach
                            </select>
                        </div>
                    @endif
                    <fieldset>
                        <legend class="text-sm font-medium text-gray-700">{{ __('store.shop.price') }}</legend>
                        <div class="mt-1 flex items-center gap-2">
                            <input type="number" name="min" min="0" step="1" value="{{ $filters['min'] ?? '' }}" class="{{ $field }}" aria-label="{{ __('store.shop.min_price') }}" placeholder="{{ __('store.shop.min') }}">
                            <span class="text-gray-400" aria-hidden="true">–</span>
                            <input type="number" name="max" min="0" step="1" value="{{ $filters['max'] ?? '' }}" class="{{ $field }}" aria-label="{{ __('store.shop.max_price') }}" placeholder="{{ __('store.shop.max') }}">
                        </div>
                    </fieldset>
                    <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="in_stock" value="1" @checked($filters['in_stock'] ?? false) class="rounded border-gray-300"> {{ __('store.shop.in_stock_only') }}</label>
                    <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="sale" value="1" @checked($filters['sale'] ?? false) class="rounded border-gray-300"> {{ __('store.shop.on_sale_only') }}</label>
                    <div class="flex items-center gap-3">
                        <x-primary-button>{{ __('store.shop.apply') }}</x-primary-button>
                        <a href="{{ url()->current() }}" class="text-sm text-gray-600 underline">{{ __('store.shop.clear') }}</a>
                    </div>
                </form>

                @if ($categories->isNotEmpty())
                    <nav aria-label="{{ __('store.shop.categories') }}">
                        <h2 class="text-sm font-semibold text-gray-900">{{ __('store.shop.categories') }}</h2>
                        <ul class="mt-2 space-y-1 text-sm">
                            <li><a href="{{ route('shop.index') }}" @class(['block rounded-md px-2 py-1', 'bg-brand-50 font-semibold text-brand-800' => ! $category && ! $brand, 'text-gray-700 hover:bg-gray-50' => $category || $brand])>{{ __('store.shop.all_products') }}</a></li>
                            @foreach ($categories as $item)
                                <li>
                                    <a href="{{ route('shop.category', $item->slug) }}" @class(['block rounded-md px-2 py-1', 'bg-brand-50 font-semibold text-brand-800' => $category?->id === $item->id, 'text-gray-700 hover:bg-gray-50' => $category?->id !== $item->id])>{{ $item->localized('name') }}</a>
                                    @if ($item->children->isNotEmpty())
                                        <ul class="ms-3 mt-1 space-y-1 border-s border-gray-100 ps-2">
                                            @foreach ($item->children as $child)
                                                <li><a href="{{ route('shop.category', $child->slug) }}" @class(['block rounded-md px-2 py-1', 'font-semibold text-brand-800' => $category?->id === $child->id, 'text-gray-600 hover:bg-gray-50' => $category?->id !== $child->id])>{{ $child->localized('name') }}</a></li>
                                            @endforeach
                                        </ul>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    </nav>
                @endif
            </aside>

            <section aria-labelledby="shop-results">
                <h2 id="shop-results" class="sr-only">{{ __('store.shop.results') }}</h2>
                @if (session('cart-added'))
                    <p role="status" class="mb-4 rounded-md bg-green-50 px-3 py-2 text-sm text-green-800">{{ __('store.cart.added', ['product' => session('cart-added')]) }} <a href="{{ route('cart.show') }}" class="font-semibold underline">{{ __('store.cart.view') }}</a></p>
                @endif
                <p class="text-sm text-gray-600">{{ trans_choice('store.shop.count', $products->total(), ['count' => $products->total()]) }}</p>
                @if ($products->isEmpty())
                    <p class="mt-6 rounded-2xl border border-dashed border-gray-300 px-6 py-12 text-center text-sm text-gray-500" data-test="shop-empty">{{ __('store.shop.empty') }}</p>
                @else
                    <div class="mt-4 grid grid-cols-2 gap-4 sm:grid-cols-3 xl:grid-cols-4">
                        @foreach ($products as $product)
                            @include('store._product-card', ['product' => $product])
                        @endforeach
                    </div>
                    <div class="mt-6">{{ $products->links() }}</div>
                @endif
            </section>
        </div>
    </div>
</x-layouts.public>
