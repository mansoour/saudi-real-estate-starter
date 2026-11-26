<x-layouts.public :title="__('store.orders.track_title')">
    <div class="mx-auto max-w-md px-4 py-12 sm:px-6" data-test="order-track">
        <h1 class="font-display text-3xl font-bold text-gray-900">{{ __('store.orders.track_title') }}</h1>
        <p class="mt-2 text-sm text-gray-600">{{ __('store.orders.track_intro') }}</p>
        <form method="POST" action="{{ route('orders.track.find') }}" class="mt-6 space-y-4">
            @csrf
            <div>
                <x-input-label for="number" :value="__('store.orders.number')" />
                <x-text-input id="number" name="number" :value="old('number')" required maxlength="20" dir="ltr" class="mt-1 block w-full" placeholder="1001" />
                <x-input-error :messages="$errors->get('number')" class="mt-1" />
            </div>
            <div>
                <x-input-label for="email" :value="__('store.checkout.fields.email')" />
                <x-text-input id="email" name="email" type="email" :value="old('email')" required maxlength="255" dir="ltr" class="mt-1 block w-full" />
            </div>
            <x-primary-button>{{ __('store.orders.track_button') }}</x-primary-button>
        </form>
    </div>
</x-layouts.public>
