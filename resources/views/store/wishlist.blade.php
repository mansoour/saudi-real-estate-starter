<x-app-layout>
    <x-slot name="title">{{ __('store.wishlist.title') }}</x-slot>
    <x-slot name="header">
        <x-account.header icon="heart" :title="__('store.wishlist.title')" :intro="__('store.wishlist.intro')" />
    </x-slot>

    <x-account.page>
        @if ($items->isEmpty())
            <div class="rounded-2xl border border-dashed border-gray-300 bg-white px-6 py-12 text-center" data-test="wishlist-empty">
                <p class="text-gray-600">{{ __('store.wishlist.none') }}</p>
                <a href="{{ route('shop.index') }}" class="mt-4 inline-flex rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-on-primary hover:bg-brand-700">{{ __('store.cart.continue') }}</a>
            </div>
        @else
            <div class="grid grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-4" data-test="wishlist-list">
                @foreach ($items as $item)
                    <div class="space-y-2">
                        @include('store._product-card', ['product' => $item->product])
                        <form method="POST" action="{{ route('wishlist.toggle', $item->product) }}">
                            @csrf
                            <button type="submit" class="text-sm text-gray-600 underline hover:text-red-700">{{ __('store.wishlist.remove') }}</button>
                        </form>
                    </div>
                @endforeach
            </div>
        @endif
    </x-account.page>
</x-app-layout>
