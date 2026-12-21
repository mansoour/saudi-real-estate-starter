{{-- Staff's own questions on a request form (Admin → Properties → Request forms), sent under answers[key]. $questions: the form's fields; $dark styles them for the property page's dark box. --}}
@php
    $dark ??= false;
    $locale = app()->getLocale();
    $fieldClass = 'mt-1 block w-full rounded-md border-gray-300 text-sm text-gray-900 shadow-sm focus:border-brand-500 focus:ring-brand-500';
    $labelClass = $dark ? 'block text-sm font-medium text-white' : 'block text-sm font-medium text-gray-700';
    $errorClass = $dark ? 'mt-1 text-sm text-red-200' : 'mt-1 text-sm text-red-600';
    $pick = fn (array $names) => $names[$locale] ?? $names[config('app.fallback_locale', 'en')] ?? (reset($names) ?: '');
@endphp
@if ($questions !== [])
    <div class="grid gap-4 sm:grid-cols-2" data-test="request-questions">
        @foreach ($questions as $question)
            @php
                $id = 'q-'.$question['key'];
                $name = 'answers['.$question['key'].']';
                $old = old('answers.'.$question['key']);
            @endphp
            <div @class(['sm:col-span-2' => in_array($question['type'], ['textarea', 'checkbox'], true) || $dark])>
                @if ($question['type'] === 'checkbox')
                    <label class="flex items-start gap-2 text-sm {{ $dark ? 'text-white' : 'text-gray-700' }}">
                        <input type="hidden" name="{{ $name }}" value="0">
                        <input id="{{ $id }}" type="checkbox" name="{{ $name }}" value="1" @checked($old) @required($question['required']) class="mt-0.5 rounded border-gray-300 text-brand-600">
                        <span>{{ $pick($question['label']) }}</span>
                    </label>
                @else
                    <label for="{{ $id }}" class="{{ $labelClass }}">{{ $pick($question['label']) }} @unless ($question['required'])<span class="font-normal opacity-75">{{ __('requests.optional') }}</span>@endunless</label>
                    @switch($question['type'])
                        @case('textarea')
                            <textarea id="{{ $id }}" name="{{ $name }}" rows="3" maxlength="2000" class="{{ $fieldClass }}" @required($question['required'])>{{ $old }}</textarea>
                            @break
                        @case('select')
                            <select id="{{ $id }}" name="{{ $name }}" class="{{ $fieldClass }}" @required($question['required'])>
                                <option value="">{{ __('requests.choose') }}</option>
                                @foreach ($question['options'] ?? [] as $index => $option)
                                    <option value="{{ $index }}" @selected((string) $old === (string) $index)>{{ $pick((array) $option) }}</option>
                                @endforeach
                            </select>
                            @break
                        @default
                            <input id="{{ $id }}" name="{{ $name }}" type="{{ $question['type'] === 'number' ? 'number' : ($question['type'] === 'date' ? 'date' : 'text') }}" @if ($question['type'] === 'number') min="0" inputmode="decimal" dir="ltr" @endif maxlength="500" value="{{ $old }}" class="{{ $fieldClass }}" @required($question['required'])>
                    @endswitch
                @endif
                @error('answers.'.$question['key'])<p class="{{ $errorClass }}">{{ $message }}</p>@enderror
            </div>
        @endforeach
    </div>
@endif
