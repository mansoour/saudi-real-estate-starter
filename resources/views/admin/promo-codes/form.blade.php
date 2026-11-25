<x-layouts.admin :title="$code->exists ? __('admin.promo_codes.edit_title', ['code' => $code->code]) : __('admin.promo_codes.create')">
    <x-admin.section-tabs section="marketing" />
    <a href="{{ route('admin.promo-codes.index') }}" class="text-sm text-gray-600 underline">{{ __('admin.common.back') }}</a>

    @php
        $tz = config('saas.business_timezone');
        $field = 'mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm';
    @endphp
    <form method="POST" action="{{ $code->exists ? route('admin.promo-codes.update', $code) : route('admin.promo-codes.store') }}" class="mt-4 grid gap-6 lg:grid-cols-2" data-test="promo-form">
        @csrf
        @if ($code->exists) @method('PUT') @endif

        <section class="space-y-4 rounded-2xl border border-gray-200 bg-white p-5">
            <h2 class="flex items-center gap-2 font-semibold text-gray-900">@svg('lucide-ticket-percent', 'h-5 w-5 text-brand-700', ['aria-hidden' => 'true']){{ __('admin.promo_codes.sections.code') }}</h2>
            <div>
                <x-input-label for="code" :value="__('admin.promo_codes.fields.code')" />
                <x-text-input id="code" name="code" :value="old('code', $code->code)" required dir="ltr" maxlength="40" class="mt-1 block w-full font-mono uppercase" />
                <p class="mt-1 text-xs text-gray-500">{{ __('admin.promo_codes.hints.code') }}</p>
                <x-input-error :messages="$errors->get('code')" class="mt-1" />
            </div>
            <div>
                <x-input-label for="description" :value="__('admin.promo_codes.fields.description')" />
                <x-text-input id="description" name="description" :value="old('description', $code->description)" maxlength="255" class="mt-1 block w-full" />
            </div>
            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <x-input-label for="discount_percent" :value="__('admin.promo_codes.fields.discount_percent')" />
                    <x-text-input id="discount_percent" name="discount_percent" type="number" min="1" max="90" :value="old('discount_percent', $code->discount_percent)" required class="mt-1 block w-full" />
                    <x-input-error :messages="$errors->get('discount_percent')" class="mt-1" />
                </div>
                <div>
                    <x-input-label for="max_uses_per_member" :value="__('admin.promo_codes.fields.max_uses_per_member')" />
                    <x-text-input id="max_uses_per_member" name="max_uses_per_member" type="number" min="1" max="100" :value="old('max_uses_per_member', $code->max_uses_per_member ?? 1)" required class="mt-1 block w-full" />
                </div>
            </div>
            <label class="flex items-center gap-2 text-sm"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" @checked(old('is_active', $code->is_active ?? true)) class="rounded border-gray-300"> {{ __('admin.promo_codes.fields.is_active') }}</label>
        </section>

        <section class="space-y-4 rounded-2xl border border-gray-200 bg-white p-5">
            <h2 class="flex items-center gap-2 font-semibold text-gray-900">@svg('lucide-handshake', 'h-5 w-5 text-brand-700', ['aria-hidden' => 'true']){{ __('admin.promo_codes.sections.partner') }}</h2>
            <div>
                <x-input-label for="partner_id" :value="__('admin.promo_codes.fields.partner')" />
                <select id="partner_id" name="partner_id" class="{{ $field }}">
                    <option value="">{{ __('admin.promo_codes.no_partner') }}</option>
                    @foreach ($partners as $partner)
                        <option value="{{ $partner->id }}" @selected((int) old('partner_id', $code->partner_id) === $partner->id)>{{ $partner->full_name }}</option>
                    @endforeach
                </select>
                <p class="mt-1 text-xs text-gray-500">{{ __('admin.promo_codes.hints.partner') }}</p>
            </div>
            <div>
                <x-input-label for="commission_percent" :value="__('admin.promo_codes.fields.commission_percent')" />
                <x-text-input id="commission_percent" name="commission_percent" type="number" min="0" max="90" :value="old('commission_percent', $code->commission_percent)" class="mt-1 block w-full" />
                <p class="mt-1 text-xs text-gray-500">{{ __('admin.promo_codes.hints.commission') }}</p>
                <x-input-error :messages="$errors->get('commission_percent')" class="mt-1" />
            </div>
        </section>

        <section class="space-y-4 rounded-2xl border border-gray-200 bg-white p-5 lg:col-span-2">
            <h2 class="flex items-center gap-2 font-semibold text-gray-900">@svg('lucide-sliders-horizontal', 'h-5 w-5 text-brand-700', ['aria-hidden' => 'true']){{ __('admin.promo_codes.sections.limits') }}</h2>
            <div class="grid gap-4 sm:grid-cols-3">
                <div>
                    <x-input-label for="starts_at" :value="__('admin.promo_codes.fields.starts_at')" />
                    <x-text-input id="starts_at" name="starts_at" type="datetime-local" :value="old('starts_at', $code->starts_at?->timezone($tz)->format('Y-m-d\TH:i'))" class="mt-1 block w-full" />
                </div>
                <div>
                    <x-input-label for="ends_at" :value="__('admin.promo_codes.fields.ends_at')" />
                    <x-text-input id="ends_at" name="ends_at" type="datetime-local" :value="old('ends_at', $code->ends_at?->timezone($tz)->format('Y-m-d\TH:i'))" class="mt-1 block w-full" />
                    <x-input-error :messages="$errors->get('ends_at')" class="mt-1" />
                </div>
                <div>
                    <x-input-label for="max_uses" :value="__('admin.promo_codes.fields.max_uses')" />
                    <x-text-input id="max_uses" name="max_uses" type="number" min="1" :value="old('max_uses', $code->max_uses)" class="mt-1 block w-full" />
                    <p class="mt-1 text-xs text-gray-500">{{ __('admin.promo_codes.hints.max_uses') }}</p>
                </div>
            </div>
            <div class="grid gap-4 sm:grid-cols-2">
                <fieldset>
                    <legend class="text-sm font-medium text-gray-700">{{ __('admin.promo_codes.fields.plans') }}</legend>
                    <div class="mt-2 flex flex-wrap gap-3">
                        @foreach ($plans as $plan)
                            <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="plan_ids[]" value="{{ $plan->id }}" @checked(in_array($plan->id, old('plan_ids', $code->plan_ids ?? []))) class="rounded border-gray-300"> {{ $plan->localized('name') }}</label>
                        @endforeach
                    </div>
                    <p class="mt-1 text-xs text-gray-500">{{ __('admin.promo_codes.hints.plans') }}</p>
                </fieldset>
                <fieldset>
                    <legend class="text-sm font-medium text-gray-700">{{ __('admin.promo_codes.fields.periods') }}</legend>
                    <div class="mt-2 flex flex-wrap gap-3">
                        @foreach (array_keys(\App\Models\Plan::PERIODS) as $period)
                            <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="periods[]" value="{{ $period }}" @checked(in_array($period, old('periods', $code->periods ?? []))) class="rounded border-gray-300"> {{ __('billing.periods.'.$period) }}</label>
                        @endforeach
                    </div>
                    <p class="mt-1 text-xs text-gray-500">{{ __('admin.promo_codes.hints.periods') }}</p>
                </fieldset>
            </div>
            <label class="flex items-center gap-2 text-sm"><input type="hidden" name="first_payment_only" value="0"><input type="checkbox" name="first_payment_only" value="1" @checked(old('first_payment_only', $code->first_payment_only)) class="rounded border-gray-300"> {{ __('admin.promo_codes.fields.first_payment_only') }}</label>
        </section>

        <div class="flex flex-wrap items-center gap-3 lg:col-span-2">
            <x-primary-button>{{ __('ui.actions.save') }}</x-primary-button>
        </div>
    </form>
    @if ($code->exists)
        <form method="POST" action="{{ route('admin.promo-codes.destroy', $code) }}" class="mt-4" onsubmit="return confirm(@js(__('admin.promo_codes.delete_confirm')))">
            @csrf @method('DELETE')
            <button type="submit" class="text-sm font-medium text-red-700 underline">{{ __('admin.promo_codes.delete') }}</button>
        </form>
    @endif
</x-layouts.admin>
