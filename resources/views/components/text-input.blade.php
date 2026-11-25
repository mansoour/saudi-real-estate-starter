@props(['disabled' => false, 'value' => null])

@php
    // Input sent back after a failed check can be a list (a field saved as a list): show it as text.
    if (is_array($value)) {
        $value = implode(', ', array_filter(\Illuminate\Support\Arr::flatten($value), 'is_scalar'));
    }
@endphp

<input @disabled($disabled) @if (! is_null($value)) value="{{ $value }}" @endif {{ $attributes->merge(['class' => 'border-gray-300 focus:border-brand-500 focus:ring-brand-500 rounded-md shadow-sm']) }}>
