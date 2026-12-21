{{-- The heart on a property: members keep it in their area (/app/favorites); visitors are asked to sign in. Works without JavaScript (a form); with it, it toggles in place. --}}
@props(['property', 'size' => 'h-10 w-10'])
@php($kept = app(\App\Support\MemberFavorites::class)->has($property->id))
@auth
    <form method="POST" action="{{ route('properties.favorite', $property) }}" {{ $attributes->merge(['class' => 'relative z-10']) }}
          x-data="{ kept: @js($kept), busy: false }"
          @submit.prevent="if (busy) return; busy = true; fetch($el.action, { method: 'POST', headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': $el.querySelector('[name=_token]').value } }).then((r) => r.ok ? r.json() : Promise.reject()).then((r) => { kept = r.data.favorite; }).catch(() => $el.submit()).finally(() => { busy = false; })">
        @csrf
        <button type="submit" class="favorite-button {{ $size }}" :class="kept && 'is-kept'" @class(['is-kept' => $kept])
                :aria-pressed="kept.toString()" aria-pressed="{{ $kept ? 'true' : 'false' }}" data-test="favorite-button">
            <span class="sr-only" x-text="kept ? @js(__('ui.favorites.remove')) : @js(__('ui.favorites.add'))">{{ $kept ? __('ui.favorites.remove') : __('ui.favorites.add') }}</span>
            @svg('lucide-heart', 'h-5 w-5', ['aria-hidden' => 'true'])
        </button>
    </form>
@else
    <a href="{{ route('login') }}" data-auth-open {{ $attributes->merge(['class' => 'favorite-button relative z-10 '.$size]) }} data-test="favorite-sign-in">
        <span class="sr-only">{{ __('ui.favorites.sign_in') }}</span>
        @svg('lucide-heart', 'h-5 w-5', ['aria-hidden' => 'true'])
    </a>
@endauth
