{{-- One group of settings: its title, intro and fields. Expects $group, $definitions, $icons and $values; $heading false leaves the title out (a page that sets its own). --}}
@if ($heading ?? true)
<div>
    <h2 class="flex items-center gap-2 font-semibold text-gray-900">
        @svg('lucide-'.$icons[$group], 'h-5 w-5 text-brand-600', ['aria-hidden' => 'true'])
        {{ __("admin.settings.groups.{$group}.title") }}
    </h2>
    <p class="mt-1 text-sm text-gray-600">{{ __("admin.settings.groups.{$group}.intro") }}</p>
</div>
@endif

@foreach ($definitions as $key => $definition)
    @php($field = $definition->field())
    <div>
        @if ($definition->type === 'boolean')
            <label class="flex items-start gap-2">
                <input type="hidden" name="settings[{{ $field }}]" value="0">
                <input id="{{ $field }}" type="checkbox" name="settings[{{ $field }}]" value="1" @checked(old("settings.$field", $values[$key])) class="mt-0.5 rounded border-gray-300 text-brand-600 focus:ring-brand-500">
                <span>
                    <span class="block text-sm font-medium text-gray-700">{{ __($definition->labelKey()) }}</span>
                    <span class="block text-xs text-gray-500">{{ __($definition->hintKey()) }}</span>
                </span>
            </label>
        @elseif ($definition->type === 'localized')
            <x-admin.localized-field :name="'settings['.$field.']'" :label="__($definition->labelKey())" :value="$values[$key] ?? []" textarea :rows="2" :hint="__($definition->hintKey())" />
        @elseif ($definition->type === 'locale')
            <x-input-label :for="$field" :value="__($definition->labelKey())" />
            <select id="{{ $field }}" name="settings[{{ $field }}]" class="mt-1 block rounded-md border-gray-300 shadow-sm focus:border-brand-500 focus:ring-brand-500">
                @foreach (app(\App\Localization\LocaleRegistry::class)->active() as $code => $locale)
                    <option value="{{ $code }}" lang="{{ $code }}" @selected(old("settings.$field", $values[$key]) === $code)>{{ $locale['native_name'] }}</option>
                @endforeach
            </select>
            <p class="mt-1 text-xs text-gray-500">{{ __($definition->hintKey()) }}</p>
        @elseif ($definition->type === 'choices')
            <fieldset>
                <legend class="text-sm font-medium text-gray-700">{{ __($definition->labelKey()) }}</legend>
                <input type="hidden" name="settings[{{ $field }}][]" value="">
                <div class="mt-2 grid gap-2 sm:grid-cols-2">
                    @foreach ($definition->options as $option)
                        <label class="flex items-center gap-2 rounded-md border border-gray-200 px-3 py-2 text-sm">
                            <input type="checkbox" name="settings[{{ $field }}][]" value="{{ $option }}" @checked(in_array($option, (array) old("settings.$field", $values[$key]), true)) class="rounded border-gray-300 text-brand-600 focus:ring-brand-500">
                            {{ __("admin.settings.fields.{$field}.options.{$option}") }}
                        </label>
                    @endforeach
                </div>
                <p class="mt-1 text-xs text-gray-500">{{ __($definition->hintKey()) }}</p>
            </fieldset>
        @elseif ($definition->type === 'choice')
            <x-input-label :for="$field" :value="__($definition->labelKey())" />
            <select id="{{ $field }}" name="settings[{{ $field }}]" class="mt-1 block rounded-md border-gray-300 shadow-sm focus:border-brand-500 focus:ring-brand-500">
                @foreach ($definition->options as $option)
                    <option value="{{ $option }}" @selected(old("settings.$field", $values[$key]) === $option)>{{ __("admin.settings.fields.{$field}.options.{$option}") }}</option>
                @endforeach
            </select>
            <p class="mt-1 text-xs text-gray-500">{{ __($definition->hintKey()) }}</p>
        @else
            <x-input-label :for="$field" :value="__($definition->labelKey())" />
            <x-text-input :id="$field" :name="'settings['.$field.']'" :type="match ($definition->type) { 'integer', 'decimal' => 'number', 'email' => 'email', default => 'text' }"
                          :step="$definition->type === 'decimal' ? '0.01' : null" :value="old('settings.'.$field, $values[$key])" dir="ltr" class="mt-1 block w-full" />
            <p class="mt-1 text-xs text-gray-500">{{ __($definition->hintKey()) }}</p>
        @endif
        <x-input-error :messages="$errors->get('settings.'.$field)" class="mt-2" />
    </div>
@endforeach
