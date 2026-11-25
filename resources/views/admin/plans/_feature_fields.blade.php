{{-- Feature fields. Expects optional $feature. --}}
<div>
    <x-input-label :for="'feature-code-'.($feature?->id ?? 'new')" :value="__('admin.plans.fields.code')" />
    @if ($feature && \App\Billing\FeatureCatalog::has($feature->code))
        {{-- The application checks this code, so it cannot change. --}}
        <input type="hidden" name="code" value="{{ $feature->code }}">
        <p class="mt-1 font-mono text-xs text-gray-600" dir="ltr">{{ $feature->code }}</p>
    @else
        <x-text-input :id="'feature-code-'.($feature?->id ?? 'new')" name="code" :value="old('code', $feature?->code)" dir="ltr" required class="mt-1 block w-full" />
        <p class="mt-1 text-xs text-gray-500">{{ __('admin.plans.feature_code_hint') }}</p>
    @endif
</div>
<x-admin.localized-field name="name" :label="__('admin.plans.fields.name')" :value="$feature?->name ?? []" required />
<div>
    <x-input-label :for="'feature-sort-'.($feature?->id ?? 'new')" :value="__('admin.plans.fields.sort_order')" />
    <x-text-input :id="'feature-sort-'.($feature?->id ?? 'new')" name="sort_order" type="number" min="0" :value="old('sort_order', $feature?->sort_order ?? 0)" class="mt-1 block w-24" />
</div>
