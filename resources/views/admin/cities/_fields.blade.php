{{-- The fields shared by types, cities and districts: a name per language side by side, the order, and the switches. $item is the record (or null for a new one); $code shows the code field for a new one. --}}
@php
    $locales = app(\App\Localization\LocaleRegistry::class)->active();
    $field = 'mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-brand-500 focus:ring-brand-500';
    $prefix ??= 'f';
@endphp
<div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-[repeat(auto-fit,minmax(10rem,1fr))]">
    @if ($item === null)
        <div>
            <label for="{{ $prefix }}-code" class="block text-xs font-medium text-gray-600">{{ __('places.admin.code') }}</label>
            <input id="{{ $prefix }}-code" name="code" required maxlength="40" pattern="[a-z][a-z0-9_]*" dir="ltr" value="{{ old('code') }}" class="{{ $field }} font-mono" placeholder="al_malqa">
        </div>
    @endif
    @foreach ($locales as $code => $locale)
        <div>
            <label for="{{ $prefix }}-name-{{ $code }}" class="block text-xs font-medium text-gray-600">{{ __('places.admin.name') }} · {{ $locale['native_name'] }}</label>
            <input id="{{ $prefix }}-name-{{ $code }}" name="name[{{ $code }}]" maxlength="80" dir="{{ $locale['direction'] }}" lang="{{ $code }}" value="{{ $item?->name[$code] ?? '' }}" class="{{ $field }}" @required($loop->first)>
        </div>
    @endforeach
    <div class="max-w-[7rem]">
        <label for="{{ $prefix }}-order" class="block text-xs font-medium text-gray-600">{{ __('places.admin.order') }}</label>
        <input id="{{ $prefix }}-order" name="sort_order" type="number" min="0" max="9999" value="{{ $item?->sort_order ?? 0 }}" class="{{ $field }}">
    </div>
</div>
<div class="mt-3 flex flex-wrap items-center gap-5 text-sm">
    <label class="flex items-center gap-2"><input type="checkbox" name="is_active" value="1" @checked($item?->is_active ?? true) class="rounded border-gray-300 text-brand-600"> {{ __('places.admin.active') }}</label>
    @if ($rooms ?? false)
        <label class="flex items-center gap-2"><input type="checkbox" name="has_rooms" value="1" @checked($item?->has_rooms ?? true) class="rounded border-gray-300 text-brand-600"> {{ __('places.admin.has_rooms') }}</label>
    @endif
</div>
