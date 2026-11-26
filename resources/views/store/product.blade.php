@php
    $store = app(\App\Store\Store::class);
    $name = (string) $product->localized('name');
    app(\App\Support\PageMeta::class)->describe($product->localized('seo_description') ?: $product->localized('summary'));
    $images = $product->images;
    $hasVariants = $product->variants->isNotEmpty();
    $available = $hasVariants ? null : $product->available();
    $stars = fn (int $rating, string $size = 'h-4 w-4') => collect(range(1, 5))->map(fn ($n) => svg('lucide-star', ['class' => $size.' '.($n <= $rating ? 'fill-current text-amber-500' : 'text-gray-300'), 'aria-hidden' => 'true'])->toHtml())->implode('');
    $offer = [
        '@context' => 'https://schema.org', '@type' => 'Product', 'name' => $name, 'sku' => $product->sku,
        'description' => $product->localized('summary'), 'image' => $images->map(fn ($image) => $image->url())->all(),
        'brand' => $product->brand ? ['@type' => 'Brand', 'name' => $product->brand->localized('name')] : null,
        'offers' => ['@type' => 'Offer', 'price' => number_format($product->priceRange()[0], 2, '.', ''), 'priceCurrency' => $store->currency(), 'url' => $product->url(),
            'availability' => $product->inStock() ? 'https://schema.org/InStock' : 'https://schema.org/OutOfStock'],
        'aggregateRating' => $product->rating_count > 0 ? ['@type' => 'AggregateRating', 'ratingValue' => (float) $product->rating_average, 'reviewCount' => $product->rating_count] : null,
    ];
@endphp
<x-layouts.public :title="$product->localized('seo_title') ?: $name">
    <x-structured-data :items="[array_filter($offer, fn ($value) => $value !== null)]" />
    <div class="mx-auto max-w-7xl px-4 py-8 sm:px-6 lg:px-8" data-test="product-page"
         x-data="productPage(@js(['variants' => $variants, 'options' => $product->options->map(fn ($option) => $option->values->pluck('id'))->values(), 'price' => (float) $product->price, 'compare' => $product->compare_at_price !== null ? (float) $product->compare_at_price : null, 'available' => $available, 'cover' => $images->first()?->url(800)]))">
        <nav aria-label="{{ __('store.shop.breadcrumb') }}" class="text-sm text-gray-600">
            <a href="{{ route('shop.index') }}" class="hover:underline">{{ __('store.shop.title') }}</a>
            @if ($product->category)
                <span aria-hidden="true">/</span> <a href="{{ route('shop.category', $product->category->slug) }}" class="hover:underline">{{ $product->category->localized('name') }}</a>
            @endif
        </nav>

        <div class="mt-4 grid gap-8 lg:grid-cols-2">
            {{-- Pictures: the chosen one large, the others to pick from. --}}
            <section aria-label="{{ __('store.product.pictures') }}">
                <div class="aspect-square overflow-hidden rounded-2xl border border-gray-200 bg-gray-50">
                    @if ($images->isNotEmpty())
                        <img :src="image" src="{{ $images->first()->url(800) }}" alt="{{ $images->first()->localized('alt') ?: $name }}" class="h-full w-full object-contain">
                    @else
                        <span class="flex h-full w-full items-center justify-center text-gray-300">@svg('lucide-'.($product->isDigital() ? 'download' : 'package'), 'h-16 w-16', ['aria-hidden' => 'true'])</span>
                    @endif
                </div>
                @if ($images->count() > 1)
                    <div class="mt-3 flex gap-2 overflow-x-auto">
                        @foreach ($images as $picture)
                            <button type="button" class="h-16 w-16 shrink-0 overflow-hidden rounded-lg border border-gray-200 focus:ring-2 focus:ring-brand-500" @click="image = @js($picture->url(800))" aria-label="{{ __('store.product.show_picture', ['number' => $loop->iteration]) }}">
                                <img src="{{ $picture->url(480) }}" alt="" class="h-full w-full object-cover">
                            </button>
                        @endforeach
                    </div>
                @endif
            </section>

            <section aria-labelledby="product-title" class="space-y-5">
                <div>
                    @if ($product->brand)
                        <a href="{{ route('shop.brand', $product->brand->slug) }}" class="text-sm font-medium text-brand-700 hover:underline">{{ $product->brand->localized('name') }}</a>
                    @endif
                    <h1 id="product-title" class="font-display text-3xl font-bold text-gray-900">{{ $name }}</h1>
                    @if ($product->rating_count > 0)
                        <a href="#reviews" class="mt-2 flex items-center gap-2 text-sm text-gray-600"><span class="flex gap-0.5">{!! $stars((int) round((float) $product->rating_average)) !!}</span> {{ trans_choice('store.product.reviews_count', $product->rating_count, ['count' => $product->rating_count]) }}</a>
                    @endif
                </div>

                <p class="flex flex-wrap items-baseline gap-3" aria-live="polite">
                    <span class="text-2xl font-bold text-brand-800" x-text="money(currentPrice())">{{ $store->money($product->priceRange()[0]) }}</span>
                    <span class="text-gray-500 line-through" x-show="currentCompare() > currentPrice()" x-text="money(currentCompare())" @if (! $product->onSale()) x-cloak @endif>{{ $product->onSale() ? $store->money($product->compare_at_price) : '' }}</span>
                    <span class="text-xs text-gray-500">{{ $store->pricesIncludeTax() && $store->taxPercent() > 0 ? __('store.product.tax_included') : ($store->taxPercent() > 0 ? __('store.product.tax_added', ['percent' => $store->taxPercent()]) : '') }}</span>
                </p>

                @if ($product->localized('summary'))
                    <p class="text-gray-700">{{ $product->localized('summary') }}</p>
                @endif

                @if (session('cart-added'))
                    <p role="status" class="rounded-md bg-green-50 px-3 py-2 text-sm text-green-800" data-test="cart-added">{{ __('store.cart.added', ['product' => session('cart-added')]) }} <a href="{{ route('cart.show') }}" class="font-semibold underline">{{ __('store.cart.view') }}</a></p>
                @endif
                @error('cart')<p role="alert" class="rounded-md bg-red-50 px-3 py-2 text-sm text-red-800">{{ $message }}</p>@enderror

                @if (! $store->catalogOnly())
                    <form method="POST" action="{{ route('cart.add') }}" class="space-y-4" data-test="add-to-cart">
                        @csrf
                        <input type="hidden" name="product_id" value="{{ $product->id }}">
                        <input type="hidden" name="variant_id" :value="variant ? variant.id : ''">
                        @foreach ($product->options as $index => $option)
                            <fieldset>
                                <legend class="text-sm font-medium text-gray-700">{{ $option->localized('name') }}</legend>
                                <div class="mt-2 flex flex-wrap gap-2">
                                    @foreach ($option->values as $value)
                                        <button type="button" @click="choose({{ $index }}, {{ $value->id }})"
                                                :class="chosen[{{ $index }}] === {{ $value->id }} ? 'border-brand-600 bg-brand-50 text-brand-800 ring-1 ring-brand-600' : 'border-gray-300 text-gray-700 hover:border-gray-400'"
                                                :aria-pressed="(chosen[{{ $index }}] === {{ $value->id }}).toString()"
                                                class="rounded-lg border px-3 py-1.5 text-sm font-medium">{{ $value->localized('value') }}</button>
                                    @endforeach
                                </div>
                            </fieldset>
                        @endforeach

                        <p class="text-sm" aria-live="polite">
                            @if ($hasVariants)
                                <span x-show="! variant" class="text-gray-600">{{ __('store.product.choose_options') }}</span>
                            @endif
                            <span x-show="soldOut()" x-cloak class="font-medium text-red-700">{{ __('store.shop.out_of_stock') }}</span>
                            @if ($showStock)
                                <span x-show="! soldOut() && left() !== null && left() <= {{ max(1, $lowStock) }}" x-cloak class="font-medium text-amber-700" x-text="@js(__('store.product.only_left', ['count' => '__COUNT__'])).replace('__COUNT__', left())"></span>
                            @endif
                        </p>

                        <div class="flex flex-wrap items-end gap-3">
                            <div>
                                <label for="quantity" class="text-sm font-medium text-gray-700">{{ __('store.cart.quantity') }}</label>
                                <input id="quantity" name="quantity" type="number" min="1" max="{{ $product->max_per_order ?? 99 }}" value="1" class="mt-1 block w-20 rounded-md border-gray-300 text-sm shadow-sm">
                            </div>
                            <button type="submit" :disabled="soldOut() || (needsVariant && ! variant)" class="inline-flex items-center gap-2 rounded-xl bg-brand-600 px-5 py-2.5 text-sm font-semibold text-on-primary shadow-sm hover:bg-brand-700 disabled:cursor-not-allowed disabled:opacity-50" data-test="add-to-cart-button">
                                @svg('lucide-shopping-cart', 'h-4 w-4 rtl:-scale-x-100', ['aria-hidden' => 'true']) {{ __('store.product.add_to_cart') }}
                            </button>
                            <button type="submit" name="buy_now" value="1" :disabled="soldOut() || (needsVariant && ! variant)" class="rounded-xl px-4 py-2.5 text-sm font-semibold text-brand-800 ring-1 ring-brand-300 hover:bg-brand-50 disabled:opacity-50">{{ __('store.product.buy_now') }}</button>
                        </div>
                    </form>
                @endif

                <div class="flex flex-wrap items-center gap-4 text-sm text-gray-600">
                    @if ($product->isDigital())
                        <span class="inline-flex items-center gap-1.5">@svg('lucide-zap', 'h-4 w-4 text-brand-600', ['aria-hidden' => 'true']) {{ __('store.product.delivery.'.$product->delivery_mode) }}</span>
                    @else
                        <span class="inline-flex items-center gap-1.5">@svg('lucide-truck', 'h-4 w-4 text-brand-600 rtl:-scale-x-100', ['aria-hidden' => 'true']) {{ __('store.product.ships') }}</span>
                    @endif
                    @if ($product->sku)
                        <span>{{ __('store.product.sku') }}: <span dir="ltr" x-text="variant && variant.sku ? variant.sku : @js($product->sku)">{{ $product->sku }}</span></span>
                    @endif
                    @auth
                        @if (app(\App\Settings\SettingsService::class)->get('store.wishlist'))
                            <form method="POST" action="{{ route('wishlist.toggle', $product) }}">
                                @csrf
                                <button type="submit" class="inline-flex items-center gap-1.5 font-medium text-brand-700 hover:underline" data-test="wishlist-toggle">
                                    @svg('lucide-heart', 'h-4 w-4 '.($inWishlist ? 'fill-current' : ''), ['aria-hidden' => 'true']) {{ $inWishlist ? __('store.product.saved') : __('store.product.save') }}
                                </button>
                            </form>
                        @endif
                    @endauth
                </div>

                @if ($product->localized('description'))
                    <div class="prose prose-sm max-w-none border-t border-gray-100 pt-5 text-gray-700">{!! \Illuminate\Support\Str::markdown((string) $product->localized('description'), ['html_input' => 'strip', 'allow_unsafe_links' => false]) !!}</div>
                @endif
            </section>
        </div>

        {{-- Reviews from customers who bought it, approved by staff. --}}
        @if (app(\App\Settings\SettingsService::class)->get('store.reviews'))
            <section id="reviews" class="mt-12 border-t border-gray-100 pt-8" aria-labelledby="reviews-title">
                <h2 id="reviews-title" class="font-display text-xl font-bold text-gray-900">{{ __('store.product.reviews') }}</h2>
                @if (session('review-status'))
                    <p role="status" class="mt-3 rounded-md bg-green-50 px-3 py-2 text-sm text-green-800">{{ __('store.product.review_sent') }}</p>
                @endif
                @error('review')<p role="alert" class="mt-3 rounded-md bg-red-50 px-3 py-2 text-sm text-red-800">{{ $message }}</p>@enderror
                @if ($reviews->isEmpty())
                    <p class="mt-3 text-sm text-gray-600">{{ __('store.product.no_reviews') }}</p>
                @else
                    <ul class="mt-4 grid gap-4 md:grid-cols-2">
                        @foreach ($reviews as $review)
                            <li class="rounded-2xl border border-gray-200 p-4">
                                <p class="flex items-center gap-2"><span class="flex gap-0.5" aria-label="{{ __('store.product.rating', ['rating' => $review->rating]) }}">{!! $stars($review->rating) !!}</span> <span class="text-sm font-semibold">{{ $review->title }}</span></p>
                                @if ($review->body)<p class="mt-2 text-sm text-gray-700" dir="auto">{{ $review->body }}</p>@endif
                                <p class="mt-2 text-xs text-gray-500">{{ $review->user?->firstName() }} · {{ $review->created_at->locale(app()->getLocale())->translatedFormat('j M Y') }} · {{ __('store.product.verified_buyer') }}</p>
                                @if ($review->reply)
                                    <p class="mt-3 rounded-lg bg-gray-50 p-3 text-sm text-gray-700"><span class="font-semibold">{{ __('store.product.store_reply') }}</span> {{ $review->reply }}</p>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @endif

                @if ($canReview)
                    <form method="POST" action="{{ route('shop.reviews.store', $product) }}" class="mt-6 max-w-xl space-y-3 rounded-2xl border border-gray-200 p-5" data-test="review-form">
                        @csrf
                        <h3 class="font-semibold">{{ $myReview ? __('store.product.change_review') : __('store.product.write_review') }}</h3>
                        <fieldset>
                            <legend class="text-sm font-medium text-gray-700">{{ __('store.product.your_rating') }}</legend>
                            <div class="mt-1 flex gap-3">
                                @foreach (range(5, 1) as $rating)
                                    <label class="flex items-center gap-1 text-sm"><input type="radio" name="rating" value="{{ $rating }}" @checked((int) old('rating', $myReview?->rating ?? 5) === $rating) required> {{ $rating }}</label>
                                @endforeach
                            </div>
                        </fieldset>
                        <div>
                            <x-input-label for="review-title" :value="__('store.product.review_title')" />
                            <x-text-input id="review-title" name="title" maxlength="120" :value="old('title', $myReview?->title)" class="mt-1 block w-full" />
                        </div>
                        <div>
                            <x-input-label for="review-body" :value="__('store.product.review_body')" />
                            <textarea id="review-body" name="body" rows="3" maxlength="2000" class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm">{{ old('body', $myReview?->body) }}</textarea>
                        </div>
                        <x-primary-button>{{ __('store.product.send_review') }}</x-primary-button>
                    </form>
                @endif
            </section>
        @endif

        @if ($related->isNotEmpty())
            <section class="mt-12 border-t border-gray-100 pt-8" aria-labelledby="related-title">
                <h2 id="related-title" class="font-display text-xl font-bold text-gray-900">{{ __('store.product.related') }}</h2>
                <div class="mt-4 grid grid-cols-2 gap-4 sm:grid-cols-4">
                    @foreach ($related as $item)
                        @include('store._product-card', ['product' => $item])
                    @endforeach
                </div>
            </section>
        @endif
    </div>

    <script>
        function productPage(config) {
            return {
                chosen: config.options.map(() => null),
                needsVariant: config.variants.length > 0,
                variant: null,
                image: config.cover,
                formatter: new Intl.NumberFormat(document.documentElement.lang, { style: 'currency', currency: @js($store->currency()) }),
                choose(index, value) {
                    this.chosen[index] = value;
                    this.variant = config.variants.find((variant) => this.chosen.every((id) => id !== null && variant.values.includes(id))) || null;
                    if (this.variant && this.variant.image) { this.image = this.variant.image; }
                },
                currentPrice() { return this.variant ? this.variant.price : config.price; },
                currentCompare() { return this.variant ? (this.variant.compare ?? 0) : (config.compare ?? 0); },
                left() { return this.variant ? this.variant.available : config.available; },
                soldOut() { const left = this.left(); return (this.variant || ! this.needsVariant) && left !== null && left < 1; },
                money(amount) { return this.formatter.format(amount); },
            };
        }
    </script>
</x-layouts.public>
