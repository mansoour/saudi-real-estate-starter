<x-layouts.admin :title="__('admin.plans.title')">
    <x-admin.section-tabs section="billing" />
    <p class="text-sm text-gray-600">{{ __('admin.plans.intro') }}</p>
    <x-admin.stats class="mt-4" data-test="plans-counts" :items="[
        ['label' => __('admin.plans.counts.plans'), 'value' => $plans->count(), 'icon' => 'layers', 'tone' => 'brand'],
        ['label' => __('admin.plans.counts.public'), 'value' => $plans->where('is_public', true)->count(), 'icon' => 'eye', 'tone' => 'accent'],
        ['label' => __('admin.plans.counts.subscribers'), 'value' => (int) $plans->sum('members_count'), 'icon' => 'users', 'tone' => 'accent'],
        ['label' => __('admin.plans.counts.features'), 'value' => $features->count(), 'icon' => 'list-checks', 'tone' => 'brand'],
    ]" />

    @if (session('status') && Lang::has('admin.plans.status.'.session('status')))
        <p role="status" class="mt-4 rounded-md bg-green-50 px-3 py-2 text-sm text-green-800">{{ __('admin.plans.status.'.session('status')) }}</p>
    @endif

    <div class="mt-6 flex items-center justify-between">
        <h2 class="text-base font-semibold text-gray-900">{{ __('admin.plans.plans') }}</h2>
        @can(\App\Enums\Permission::PlansManage->value)
            <a href="{{ route('admin.plans.create') }}" class="rounded-md bg-primary px-3 py-1.5 text-sm font-medium text-on-primary">{{ __('admin.plans.add') }}</a>
        @endcan
    </div>

    <div class="mt-3 grid gap-4 md:grid-cols-2 xl:grid-cols-3">
        @foreach ($plans as $plan)
            <article class="rounded-lg border border-gray-200 bg-white p-4" data-test="plan-card">
                <div class="flex items-start justify-between gap-2">
                    <div>
                        <h3 class="font-semibold text-gray-900">{{ $plan->localized('name') }} <span class="font-mono text-xs text-gray-400" dir="ltr">{{ $plan->code }}</span></h3>
                        <p class="text-sm text-gray-700">{{ \App\Billing\PlanPresenter::price($plan) }}</p>
                    </div>
                    <div class="flex flex-wrap justify-end gap-1 text-xs">
                        @if ($plan->is_default)<span class="rounded-full bg-brand-100 px-2 py-0.5 text-brand-800">{{ __('admin.plans.flags.default') }}</span>@endif
                        @if ($plan->activeDiscount())<span class="rounded-full bg-rose-100 px-2 py-0.5 text-rose-800">{{ __('public.pricing.discount', ['percent' => $plan->activeDiscount()['percent']]) }}</span>@endif
                        <span @class(['rounded-full px-2 py-0.5', 'bg-green-100 text-green-800' => $plan->on_sale, 'bg-amber-100 text-amber-800' => ! $plan->on_sale])>{{ __('admin.plans.flags.'.($plan->on_sale ? 'on_sale' : 'planned')) }}</span>
                        @if ($plan->is_featured)<span class="rounded-full bg-accent px-2 py-0.5 text-on-accent">{{ __('admin.plans.flags.featured') }}</span>@endif
                        @unless ($plan->is_public)<span class="rounded-full bg-gray-100 px-2 py-0.5 text-gray-700">{{ __('admin.plans.flags.hidden') }}</span>@endunless
                    </div>
                </div>
                <p class="mt-2 text-xs text-gray-500">{{ trans_choice('admin.plans.members', $plan->members_count, ['count' => $plan->members_count]) }}</p>
                <ul class="mt-3 space-y-1 text-sm text-gray-700">
                    @foreach ($plan->features as $feature)
                        <li class="flex gap-2">@svg('lucide-check', 'mt-0.5 h-4 w-4 shrink-0 text-brand-600', ['aria-hidden' => 'true']){{ $feature->localized('name') }}@if ($feature->pivot->allowance !== null) <span class="text-xs text-gray-500">({{ trans_choice('admin.plans.allowance_meter.'.(\App\Billing\FeatureCatalog::meter($feature->code) ?? 'count'), $feature->pivot->allowance, ['count' => $feature->pivot->allowance]) }})</span>@endif</li>
                    @endforeach
                </ul>
                @can(\App\Enums\Permission::PlansManage->value)
                    <div class="mt-4 flex gap-3 border-t border-gray-100 pt-3 text-sm">
                        <a href="{{ route('admin.plans.edit', $plan) }}" class="text-brand-700 underline">{{ __('admin.common.edit') }}</a>
                        <form method="POST" action="{{ route('admin.plans.destroy', $plan) }}" onsubmit="return confirm(@js(__('admin.plans.delete_confirm')))">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="text-red-700 underline">{{ __('admin.plans.delete') }}</button>
                        </form>
                    </div>
                @endcan
            </article>
        @endforeach
    </div>

    <section class="mt-10" aria-labelledby="features-title">
        <h2 id="features-title" class="text-base font-semibold text-gray-900">{{ __('admin.plans.features') }}</h2>
        <p class="text-sm text-gray-600">{{ __('admin.plans.features_intro') }}</p>

        <div class="mt-3 overflow-x-auto rounded-lg border border-gray-200 bg-white">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50 text-xs font-medium uppercase text-gray-500">
                    <tr>
                        <th scope="col" class="px-3 py-2 text-start">{{ __('admin.plans.fields.code') }}</th>
                        <th scope="col" class="px-3 py-2 text-start">{{ __('admin.plans.fields.name') }}</th>
                        <th scope="col" class="px-3 py-2 text-start">{{ __('admin.plans.in_plans') }}</th>
                        <th scope="col" class="px-3 py-2 text-start">{{ __('admin.plans.switch') }}</th>
                        <th scope="col" class="px-3 py-2"><span class="sr-only">{{ __('admin.translations.actions') }}</span></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 align-top">
                    @foreach ($features as $feature)
                        @php($catalog = \App\Billing\FeatureCatalog::class)
                        @php($known = $catalog::has($feature->code))
                        <tr data-test="feature-row" @class(['bg-gray-50 text-gray-500' => ! $feature->is_enabled])>
                            <td class="px-3 py-2 font-mono text-xs" dir="ltr">{{ $feature->code }}</td>
                            <td class="px-3 py-2">
                                <p>{{ $feature->localized('name') }}</p>
                                <p class="mt-0.5 text-xs text-gray-500">{{ $known ? __('admin.plans.catalog.'.$feature->code) : __('admin.plans.display_only_hint') }}</p>
                                <p class="mt-1 flex flex-wrap gap-1 text-xs">
                                    @if (! $known)
                                        <span class="rounded-full bg-gray-100 px-2 py-0.5 text-gray-600">{{ __('admin.plans.badges.display_only') }}</span>
                                    @elseif ($catalog::isCore($feature->code))
                                        <span class="rounded-full bg-brand-50 px-2 py-0.5 text-brand-700">{{ __('admin.plans.badges.core') }}</span>
                                    @endif
                                    @if ($known && $catalog::isMetered($feature->code))
                                        <span class="rounded-full bg-accent/10 px-2 py-0.5 text-brand-700">{{ __('admin.plans.meters.'.$catalog::meter($feature->code)) }}</span>
                                    @endif
                                    @if ($known && $catalog::isPlanned($feature->code))
                                        <span class="rounded-full bg-amber-50 px-2 py-0.5 text-amber-800">{{ __('admin.plans.badges.planned') }}</span>
                                    @endif
                                </p>
                            </td>
                            <td class="px-3 py-2">{{ $feature->plans_count }}</td>
                            <td class="px-3 py-2">
                                @if ($known && $catalog::isCore($feature->code))
                                    <span class="text-xs text-gray-500">{{ __('admin.plans.always_on') }}</span>
                                @else
                                    @can(\App\Enums\Permission::PlansManage->value)
                                        <form method="POST" action="{{ route('admin.features.switch', $feature) }}" data-test="feature-switch-{{ $feature->code }}">
                                            @csrf
                                            @method('PATCH')
                                            <input type="hidden" name="is_enabled" value="{{ $feature->is_enabled ? 0 : 1 }}">
                                            <button type="submit" role="switch" aria-checked="{{ $feature->is_enabled ? 'true' : 'false' }}" aria-label="{{ $feature->localized('name') }}"
                                                    @class(['relative inline-flex h-6 w-11 shrink-0 items-center rounded-full transition', 'bg-brand-600' => $feature->is_enabled, 'bg-gray-300' => ! $feature->is_enabled])>
                                                <span @class(['inline-block h-5 w-5 rounded-full bg-white shadow transition', 'translate-x-5 rtl:-translate-x-5' => $feature->is_enabled, 'translate-x-0.5 rtl:-translate-x-0.5' => ! $feature->is_enabled])></span>
                                            </button>
                                        </form>
                                    @else
                                        <span class="text-xs">{{ $feature->is_enabled ? __('admin.plans.on') : __('admin.plans.off') }}</span>
                                    @endcan
                                @endif
                            </td>
                            <td class="px-3 py-2 text-end">
                                @can(\App\Enums\Permission::PlansManage->value)
                                    <details class="text-start">
                                        <summary class="cursor-pointer text-brand-700 underline">{{ __('admin.common.edit') }}</summary>
                                        <form method="POST" action="{{ route('admin.features.update', $feature) }}" class="mt-2 w-80 space-y-3">
                                            @csrf
                                            @method('PUT')
                                            @include('admin.plans._feature_fields', ['feature' => $feature])
                                            <x-primary-button>{{ __('admin.common.save') }}</x-primary-button>
                                        </form>
                                        @unless ($known)
                                            <form method="POST" action="{{ route('admin.features.destroy', $feature) }}" class="mt-2" onsubmit="return confirm(@js(__('admin.plans.delete_feature_confirm')))">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="text-sm text-red-700 underline">{{ __('admin.plans.delete') }}</button>
                                            </form>
                                        @endunless
                                    </details>
                                @endcan
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        @can(\App\Enums\Permission::PlansManage->value)
            <form method="POST" action="{{ route('admin.features.store') }}" class="mt-4 max-w-md space-y-3 rounded-lg border border-gray-200 bg-white p-4" data-test="add-feature">
                @csrf
                <h3 class="font-semibold text-gray-900">{{ __('admin.plans.add_feature') }}</h3>
                @include('admin.plans._feature_fields', ['feature' => null])
                <x-primary-button>{{ __('admin.plans.add_feature') }}</x-primary-button>
            </form>
        @endcan
    </section>
</x-layouts.admin>
