{{-- One panel of <x-admin.tabs>. Hidden, not removed, when another tab is open. --}}
@aware(['id'])
@props(['name'])

<div id="{{ $id }}-{{ $name }}" role="tabpanel" aria-labelledby="{{ $id }}-tab-{{ $name }}" tabindex="0" data-tab-panel="{{ $name }}"
     x-show="tab === @js($name)" x-cloak {{ $attributes->merge(['class' => 'mt-6 focus:outline-none']) }}>
    {{ $slot }}
</div>
