<x-layouts.admin :title="__('admin.features.title')">
    <p class="max-w-3xl text-sm text-gray-600">{{ __('admin.features.intro') }}</p>

    @if (session('status') === 'feature-saved')
        <p role="status" class="mt-4 rounded-md bg-green-50 px-3 py-2 text-sm text-green-800">{{ __('admin.features.saved') }}</p>
    @endif

    <ul class="mt-6 space-y-3" data-test="features">
        @foreach ($features as $feature)
            @php($core = \App\Billing\FeatureCatalog::isCore($feature->code))
            @php($meter = \App\Billing\FeatureCatalog::meter($feature->code))
            <li class="rounded-lg border border-gray-200 bg-white p-4" data-test="feature-{{ $feature->code }}">
                <form method="POST" action="{{ route('admin.features.update', $feature) }}" class="flex flex-wrap items-end gap-4">
                    @csrf
                    @method('PUT')
                    <div class="min-w-0 flex-1">
                        <p class="font-medium text-gray-900">{{ $feature->localized('name') }}</p>
                        @if ($description = $feature->localized('description'))
                            <p class="mt-0.5 text-sm text-gray-600">{{ $description }}</p>
                        @endif
                        <p class="mt-1 font-mono text-xs text-gray-500" dir="ltr">{{ $feature->code }}</p>
                    </div>
                    <label class="flex items-center gap-2 text-sm">
                        <input type="hidden" name="is_enabled" value="0">
                        <input type="checkbox" name="is_enabled" value="1" @checked($feature->is_enabled || $core) @disabled($core) class="rounded border-gray-300 text-brand-600">
                        {{ $core ? __('admin.features.always_on') : __('admin.features.enabled') }}
                    </label>
                    @if ($meter)
                        <div>
                            <x-input-label :for="'allowance-'.$feature->id" :value="__('admin.features.allowance.'.$meter)" />
                            <x-text-input :id="'allowance-'.$feature->id" name="allowance" type="number" min="0" :value="old('allowance', $feature->allowance)" :placeholder="__('admin.features.unlimited')" class="mt-1 block w-36" />
                        </div>
                    @endif
                    @unless ($core)
                        <x-primary-button>{{ __('ui.actions.save') }}</x-primary-button>
                    @endunless
                </form>
            </li>
        @endforeach
    </ul>
</x-layouts.admin>
