{{-- A form staff added (Admin → Properties → Request forms): its name and introduction, the visitor's details and the form's own questions. --}}
@php
    $pick = fn (array $names) => ($names = array_filter($names, 'filled')) ? ($names[app()->getLocale()] ?? $names[config('app.fallback_locale', 'en')] ?? reset($names)) : null;
    $title = $pick($form['name']) ?? $key;
    $blocked = $form['requires_login'] && ! auth()->check();
@endphp
<x-layouts.public :title="$title">
    <section class="mx-auto max-w-3xl px-4 py-10 sm:px-6 lg:px-8" data-test="custom-form" data-form="{{ $key }}">
        <x-public-page-heading :title="$title" :intro="$pick($form['intro'])" icon="clipboard-list" />
        <div class="public-surface-card mt-8 rounded-3xl border border-gray-200 p-6 sm:p-8">
            @include('requests._sent')
            @include('requests._gate', ['form' => $form])
            @unless ($blocked)
                <form method="POST" action="{{ route('forms.store', $key) }}" class="space-y-8 {{ session('status') === 'request-sent' ? 'mt-6' : '' }}" novalidate>
                    @csrf
                    @if ($form['fields'] !== [])
                        <fieldset class="space-y-4">
                            <legend class="flex items-center gap-2 font-display text-lg font-bold text-gray-900">@svg('lucide-list-checks', 'h-5 w-5 shrink-0 text-brand-600', ['aria-hidden' => 'true']){{ __('requests.custom.about') }}</legend>
                            @include('requests._questions', ['questions' => $form['fields']])
                        </fieldset>
                    @endif
                    <fieldset class="space-y-4 border-t border-gray-100 pt-6">
                        <legend class="flex items-center gap-2 font-display text-lg font-bold text-gray-900">@svg('lucide-phone', 'h-5 w-5 shrink-0 text-brand-600', ['aria-hidden' => 'true']){{ __('requests.your_details') }}</legend>
                        @include('requests._contact', ['idPrefix' => 'cf'])
                    </fieldset>
                    <div class="flex justify-end">
                        <x-primary-button>{{ __('requests.custom.submit') }}</x-primary-button>
                    </div>
                </form>
            @endunless
        </div>
    </section>
</x-layouts.public>
