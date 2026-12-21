<x-layouts.admin :title="__('admin.usage_packs.title')">
    <x-admin.section-tabs section="billing" />
    <p class="max-w-3xl text-sm text-gray-600">{{ __('admin.usage_packs.intro') }}</p>

    @if (session('status') && Lang::has('admin.usage_packs.flash.'.session('status')))
        <p role="status" class="mt-4 rounded-md bg-green-50 px-3 py-2 text-sm text-green-800">{{ __('admin.usage_packs.flash.'.session('status')) }}</p>
    @endif

    {{-- The price of one use of each feature: packs are priced from it. --}}
    <section class="mt-6 rounded-lg border border-gray-200 bg-white p-5" aria-labelledby="per-use" data-test="extra-use-prices">
        <h2 id="per-use" class="font-semibold text-gray-900">{{ __('admin.usage_packs.prices_title') }}</h2>
        <p class="mt-1 text-sm text-gray-600">{{ __('admin.usage_packs.prices_intro') }}</p>
        <form method="POST" action="{{ route('admin.usage-packs.prices') }}" class="mt-4">
            @csrf
            @method('PUT')
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($features as $code => $feature)
                    <div>
                        <x-input-label :for="'per-use-'.$code" :value="__('admin.usage_packs.features.'.$code)" />
                        <div class="mt-1 flex items-center gap-2">
                            <x-text-input :id="'per-use-'.$code" :name="'prices['.$code.']'" type="number" min="0.01" step="0.01" :value="old('prices.'.$code, $feature->extra_use_price)" class="block w-32" />
                            <span class="text-xs text-gray-500">{{ __('admin.usage_packs.per_use_unit') }}</span>
                        </div>
                        <x-input-error :messages="$errors->get('prices.'.$code)" class="mt-1" />
                    </div>
                @endforeach
            </div>
            <p class="mt-3 text-xs text-gray-500">{{ __('admin.usage_packs.prices_hint') }}</p>
            <x-primary-button class="mt-4">{{ __('ui.actions.save') }}</x-primary-button>
        </form>
    </section>

    {{-- The packs, each with its edit form. --}}
    <ul class="mt-6 space-y-3" data-test="usage-packs">
        @forelse ($packs as $pack)
            <li class="rounded-lg border border-gray-200 bg-white" x-data="{ editing: false }" data-test="usage-pack">
                <div class="flex flex-wrap items-start justify-between gap-3 p-4">
                    <div class="min-w-0">
                        <p class="flex flex-wrap items-center gap-2 font-medium text-gray-900">
                            @svg('lucide-package-plus', 'h-4 w-4 text-brand-700', ['aria-hidden' => 'true'])
                            {{ $pack->label() }} · {{ $pack->formattedPrice() }}
                            @if ($pack->discount_percent > 0)<span class="rounded-full bg-brand-100 px-2 py-0.5 text-xs font-semibold text-brand-800">−{{ $pack->discount_percent }}%</span>@endif
                            <span @class(['rounded-full px-2 py-0.5 text-xs font-medium', 'bg-green-50 text-green-700' => $pack->is_active, 'bg-gray-100 text-gray-600' => ! $pack->is_active])>{{ $pack->is_active ? __('admin.usage_packs.on_sale') : __('admin.usage_packs.off_sale') }}</span>
                        </p>
                        <p class="mt-1 text-xs text-gray-500">{{ trans_choice('admin.usage_packs.sold', $pack->payments_count, ['count' => $pack->payments_count]) }}</p>
                    </div>
                    <div class="flex items-center gap-2 text-sm">
                        <button type="button" class="rounded-md px-3 py-1.5 text-brand-700 ring-1 ring-gray-200 hover:bg-gray-50" @click="editing = ! editing" :aria-expanded="editing.toString()">{{ __('admin.common.edit') }}</button>
                        <form method="POST" action="{{ route('admin.usage-packs.destroy', $pack) }}" onsubmit="return confirm(@js(__('admin.usage_packs.delete_confirm')))">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="rounded-md px-3 py-1.5 text-red-700 ring-1 ring-gray-200 hover:bg-red-50">{{ __('admin.common.delete') }}</button>
                        </form>
                    </div>
                </div>
                <div x-show="editing" x-cloak class="border-t border-gray-100 p-4">
                    @include('admin.usage-packs._form', ['pack' => $pack, 'action' => route('admin.usage-packs.update', $pack), 'method' => 'PUT', 'features' => $features])
                </div>
            </li>
        @empty
            <li class="rounded-lg border border-dashed border-gray-300 bg-white p-6 text-sm text-gray-500">{{ __('admin.usage_packs.empty') }}</li>
        @endforelse
    </ul>

    <section class="mt-6 max-w-3xl rounded-lg border border-gray-200 bg-white p-5" aria-labelledby="new-pack">
        <h2 id="new-pack" class="font-semibold text-gray-900">{{ __('admin.usage_packs.add') }}</h2>
        <div class="mt-4">
            @include('admin.usage-packs._form', ['pack' => new \App\Models\UsagePack(['feature_code' => 'ai_writing', 'amount' => 10, 'discount_percent' => 0, 'is_active' => true]), 'action' => route('admin.usage-packs.store'), 'method' => 'POST', 'features' => $features])
        </div>
    </section>
</x-layouts.admin>
