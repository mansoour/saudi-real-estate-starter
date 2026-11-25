<x-layouts.admin :title="$plan->exists ? __('admin.plans.edit_title', ['name' => $plan->localized('name')]) : __('admin.plans.add')">
    <x-admin.section-tabs section="billing" />
    <a href="{{ route('admin.plans.index') }}" class="text-sm text-gray-600 underline">{{ __('admin.common.back') }}</a>

    <form method="POST" action="{{ $plan->exists ? route('admin.plans.update', $plan) : route('admin.plans.store') }}" class="mt-4 grid gap-6 lg:grid-cols-2">
        @csrf
        @if ($plan->exists)
            @method('PUT')
        @endif

        <div class="space-y-4 rounded-lg border border-gray-200 bg-white p-4">
            <div>
                <x-input-label for="code" :value="__('admin.plans.fields.code')" />
                <x-text-input id="code" name="code" :value="old('code', $plan->code)" dir="ltr" required class="mt-1 block w-full" />
                <x-input-error :messages="$errors->get('code')" class="mt-1" />
            </div>
            <x-admin.localized-field name="name" :label="__('admin.plans.fields.name')" :value="$plan->name ?? []" required />
            <x-admin.localized-field name="description" :label="__('admin.plans.fields.description')" :value="$plan->description ?? []" textarea :rows="3" />

            <label class="flex items-start gap-2 text-sm">
                <input type="hidden" name="is_free" value="0">
                <input type="checkbox" name="is_free" value="1" @checked(old('is_free', $plan->is_free)) class="mt-0.5 rounded border-gray-300" data-test="plan-is-free">
                <span>{{ __('admin.plans.fields.is_free') }}<span class="block text-xs text-gray-500">{{ __('admin.plans.hints.is_free') }}</span></span>
            </label>

            <fieldset class="space-y-2" data-test="plan-prices">
                <legend class="text-sm font-medium text-gray-700">{{ __('admin.plans.fields.prices') }}</legend>
                <p class="text-xs text-gray-500">{{ __('admin.plans.price_hint') }}</p>
                @foreach (array_keys(\App\Models\Plan::PERIODS) as $period)
                    @php($entry = $plan->prices[$period] ?? ['price' => null, 'active' => ! $plan->exists])
                    <div class="flex flex-wrap items-center gap-3 text-sm">
                        <label class="flex w-40 items-center gap-2">
                            <input type="hidden" name="prices[{{ $period }}][active]" value="0">
                            <input type="checkbox" name="prices[{{ $period }}][active]" value="1" @checked(old("prices.{$period}.active", $entry['active'] ?? false)) class="rounded border-gray-300">
                            {{ __("admin.plans.periods.{$period}") }}
                        </label>
                        <label class="sr-only" for="price-{{ $period }}">{{ __('admin.plans.fields.price') }} · {{ __("admin.plans.periods.{$period}") }}</label>
                        <input id="price-{{ $period }}" name="prices[{{ $period }}][price]" type="number" step="0.01" min="0" value="{{ old("prices.{$period}.price", $entry['price'] ?? null) }}" placeholder="{{ __('admin.plans.not_set') }}" dir="ltr" class="w-32 rounded-md border-gray-300 text-sm shadow-sm">
                        <x-input-error :messages="$errors->get('prices.'.$period.'.price')" />
                    </div>
                @endforeach
            </fieldset>

            <fieldset class="space-y-3 rounded-md border border-dashed border-gray-300 p-3" data-test="plan-discount">
                <legend class="px-1 text-sm font-medium text-gray-700">{{ __('admin.plans.discount.title') }}</legend>
                <p class="text-xs text-gray-500">{{ __('admin.plans.discount.hint') }}</p>
                <div class="grid gap-3 sm:grid-cols-3">
                    <div>
                        <x-input-label for="discount-percent" :value="__('admin.plans.discount.percent')" />
                        <x-text-input id="discount-percent" name="discount[percent]" type="number" min="0" max="90" :value="old('discount.percent', $plan->discount['percent'] ?? '')" dir="ltr" class="mt-1 block w-full" />
                        <x-input-error :messages="$errors->get('discount.percent')" class="mt-1" />
                    </div>
                    <div>
                        <x-input-label for="discount-starts" :value="__('admin.plans.discount.starts_on')" />
                        <x-text-input id="discount-starts" name="discount[starts_on]" type="date" :value="old('discount.starts_on', $plan->discount['starts_on'] ?? '')" dir="ltr" class="mt-1 block w-full" />
                    </div>
                    <div>
                        <x-input-label for="discount-ends" :value="__('admin.plans.discount.ends_on')" />
                        <x-text-input id="discount-ends" name="discount[ends_on]" type="date" :value="old('discount.ends_on', $plan->discount['ends_on'] ?? '')" dir="ltr" class="mt-1 block w-full" />
                        <x-input-error :messages="$errors->get('discount.ends_on')" class="mt-1" />
                    </div>
                </div>
                <x-admin.localized-field name="discount[label]" :label="__('admin.plans.discount.label')" :hint="__('admin.plans.discount.label_hint')" :value="$plan->discount['label'] ?? []" />
            </fieldset>

            <div>
                <x-input-label for="currency" :value="__('admin.plans.fields.currency')" />
                <x-text-input id="currency" name="currency" maxlength="3" :value="old('currency', $plan->currency ?? 'SAR')" dir="ltr" required class="mt-1 block w-24 uppercase" />
            </div>

            <div class="space-y-2 text-sm">
                @foreach (['on_sale', 'is_featured', 'is_public', 'is_default'] as $flag)
                    <label class="flex items-start gap-2">
                        <input type="hidden" name="{{ $flag }}" value="0">
                        <input type="checkbox" name="{{ $flag }}" value="1" @checked(old($flag, $plan->{$flag})) class="mt-0.5 rounded border-gray-300">
                        <span>{{ __("admin.plans.fields.{$flag}") }}<span class="block text-xs text-gray-500">{{ __("admin.plans.hints.{$flag}") }}</span></span>
                    </label>
                @endforeach
            </div>
            <div>
                <x-input-label for="trial_days" :value="__('admin.plans.fields.trial_days')" />
                <x-text-input id="trial_days" name="trial_days" type="number" min="0" max="365" :value="old('trial_days', $plan->trial_days ?? 0)" class="mt-1 block w-24" />
                <p class="mt-1 text-xs text-gray-500">{{ __('admin.plans.hints.trial_days') }}</p>
                <x-input-error :messages="$errors->get('trial_days')" class="mt-1" />
            </div>
            <div>
                <x-input-label for="sort_order" :value="__('admin.plans.fields.sort_order')" />
                <x-text-input id="sort_order" name="sort_order" type="number" min="0" :value="old('sort_order', $plan->sort_order ?? 0)" class="mt-1 block w-24" />
            </div>
        </div>

        <fieldset class="space-y-2 self-start rounded-lg border border-gray-200 bg-white p-4" data-test="plan-features">
            <legend class="text-sm font-semibold text-gray-900">{{ __('admin.plans.features') }}</legend>
            <p class="text-xs text-gray-500">{{ __('admin.plans.allowance_hint') }}</p>
            @foreach ($features as $feature)
                @php($included = $plan->features->firstWhere('id', $feature->id))
                @php($meter = \App\Billing\FeatureCatalog::meter($feature->code))
                <div class="flex items-center gap-3 border-t border-gray-100 py-2 text-sm">
                    <input type="hidden" name="features[{{ $feature->id }}][included]" value="0">
                    <input id="feature-{{ $feature->id }}" type="checkbox" name="features[{{ $feature->id }}][included]" value="1" @checked(old("features.{$feature->id}.included", $included !== null)) class="rounded border-gray-300">
                    <label for="feature-{{ $feature->id }}" class="grow">{{ $feature->localized('name') }} <span class="font-mono text-xs text-gray-400" dir="ltr">{{ $feature->code }}</span></label>
                    <label class="sr-only" for="allowance-{{ $feature->id }}">{{ __('admin.plans.fields.allowance') }}</label>
                    <input id="allowance-{{ $feature->id }}" type="number" min="0" name="features[{{ $feature->id }}][allowance]" value="{{ old("features.{$feature->id}.allowance", $included?->pivot->allowance) }}" placeholder="{{ __('admin.plans.unlimited') }}" class="w-28 rounded-md border-gray-300 text-sm shadow-sm" dir="ltr">
                    <span class="w-24 text-xs text-gray-500">{{ $meter ? __("admin.plans.meters.{$meter}") : '' }}</span>
                </div>
            @endforeach
        </fieldset>

        <div class="lg:col-span-2">
            <x-primary-button>{{ __('admin.common.save') }}</x-primary-button>
        </div>
    </form>
</x-layouts.admin>
