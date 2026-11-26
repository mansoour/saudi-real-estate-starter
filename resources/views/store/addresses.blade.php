<x-app-layout>
    <x-slot name="title">{{ __('store.addresses.title') }}</x-slot>
    <x-slot name="header">
        <x-account.header icon="map-pin" :title="__('store.addresses.title')" :intro="__('store.addresses.intro')" />
    </x-slot>

    <x-account.page>
        @if (session('status'))
            <p role="status" class="mb-4 rounded-md bg-green-50 px-3 py-2 text-sm text-green-800">{{ __('store.addresses.status.'.session('status')) }}</p>
        @endif
        @error('address')<p role="alert" class="mb-4 rounded-md bg-red-50 px-3 py-2 text-sm text-red-800">{{ $message }}</p>@enderror

        @if ($addresses->isEmpty())
            <div class="rounded-2xl border border-dashed border-gray-300 bg-white px-6 py-10 text-center" data-test="addresses-empty">
                <p class="text-gray-600">{{ __('store.addresses.none') }}</p>
            </div>
        @else
            <ul class="space-y-3" data-test="addresses-list">
                @foreach ($addresses as $address)
                    <li class="rounded-2xl border border-gray-200 bg-white p-4">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div class="text-sm">
                                <p class="font-semibold text-gray-900">{{ $address->label ?: $address->name ?: __('store.addresses.untitled') }}
                                    @if ($address->is_default)<span class="ms-2 rounded-full bg-brand-100 px-2 py-0.5 text-xs font-medium text-brand-800">{{ __('store.addresses.default') }}</span>@endif
                                </p>
                                <p class="mt-1 text-gray-700">{{ $address->summary() }}, {{ \App\Support\Countries::name($address->country) }}</p>
                                @if ($address->phone)<p class="text-gray-600" dir="ltr">{{ $address->phone }}</p>@endif
                            </div>
                            <div class="flex flex-wrap items-center gap-3 text-sm">
                                @unless ($address->is_default)
                                    <form method="POST" action="{{ route('addresses.default', $address) }}">@csrf<button type="submit" class="text-brand-700 underline">{{ __('store.addresses.use_as_default') }}</button></form>
                                @endunless
                                <form method="POST" action="{{ route('addresses.destroy', $address) }}" onsubmit="return confirm(@js(__('store.addresses.delete_confirm')))">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="text-red-700 underline">{{ __('store.addresses.delete') }}</button>
                                </form>
                            </div>
                        </div>
                        <details class="mt-3 border-t border-gray-100 pt-3">
                            <summary class="cursor-pointer text-sm font-medium text-brand-700">{{ __('store.addresses.edit') }}</summary>
                            <form method="POST" action="{{ route('addresses.update', $address) }}" class="mt-3">
                                @csrf @method('PUT')
                                @include('store._address-form', ['address' => $address, 'prefix' => 'address-'.$address->id])
                                <x-primary-button class="mt-4">{{ __('ui.actions.save') }}</x-primary-button>
                            </form>
                        </details>
                    </li>
                @endforeach
            </ul>
        @endif

        @unless ($full)
            <section class="mt-6 rounded-2xl border border-gray-200 bg-white p-5" aria-labelledby="new-address" data-test="address-new">
                <h2 id="new-address" class="font-semibold">{{ __('store.addresses.add') }}</h2>
                <form method="POST" action="{{ route('addresses.store') }}" class="mt-4">
                    @csrf
                    @include('store._address-form', ['address' => null, 'prefix' => 'new-address'])
                    <x-primary-button class="mt-4">{{ __('store.addresses.add') }}</x-primary-button>
                </form>
            </section>
        @endunless
    </x-account.page>
</x-app-layout>
