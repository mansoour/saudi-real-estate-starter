@props(['audience' => 'account', 'unsubscribeUrl' => null])
@php($brand = app(\App\Branding\Branding::class)->name())
<x-mail::layout>
    {{-- Header --}}
    <x-slot:header>
        <x-mail::header :url="config('app.url')">
            {{ $brand }}
        </x-mail::header>
    </x-slot:header>

    {{-- Body --}}
    {{ $slot }}

    {{-- Subcopy --}}
    @isset($subcopy)
        <x-slot:subcopy>
            <x-mail::subcopy>
                {{ $subcopy }}
            </x-mail::subcopy>
        </x-slot:subcopy>
    @endisset

    {{-- Footer --}}
    <x-slot:footer>
        <x-mail::footer>
            @if ($audience === 'newsletter')
                {{ __('ui.mail.notice_newsletter', ['brand' => $brand]) }}
                @if ($unsubscribeUrl)
                    {{ __('ui.mail.unsubscribe') }}: {{ $unsubscribeUrl }}
                @endif
            @elseif ($audience === 'request')
                {{ __('ui.mail.notice_request', ['brand' => $brand]) }}
            @else
                {{ __('ui.mail.notice', ['brand' => $brand]) }}
            @endif

            {{ __('ui.mail.independent', ['brand' => $brand]) }}

            {{ __('ui.nav.privacy') }}: {{ route('privacy') }}
            {{ __('ui.nav.terms') }}: {{ route('terms') }}

            {{ __('ui.mail.rights', ['year' => date('Y'), 'brand' => $brand]) }}
        </x-mail::footer>
    </x-slot:footer>
</x-mail::layout>
